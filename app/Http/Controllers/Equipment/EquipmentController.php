<?php

namespace App\Http\Controllers\Equipment;

use App\Enums\CalibrationResult;
use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\EquipmentRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Reports\EquipmentListReport;
use App\Reports\Export\PdfExporter;
use App\Reports\Export\XlsxExporter;
use App\Reports\ReportFilters;
use App\Services\Equipment\QrCodeService;
use App\Services\FileUploadService;
use App\Support\Input;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EquipmentController extends Controller
{
    private const LABELS_PER_PAGE = 200;

    /** About half a minute of work; Excel has no limit. */
    private const PDF_ROWS = 2000;

    public function __construct(private FileUploadService $files, private QrCodeService $qr) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('equipment.index', [
            'equipment' => $this->matching($filters)->cursorPaginate(50)->withQueryString(),
            'total' => $this->matching($filters)->count(),
            ...$filters,
            'branches' => Branch::isMulti() ? Branch::choices() : collect(),
            'departments' => Department::choices()->when($filters['branchId'], fn (Collection $departments, int $id) => $departments->where('branch_id', $id)),
        ]);
    }

    public function export(Request $request, string $format): Response|BinaryFileResponse|RedirectResponse
    {
        $filters = $this->filters($request);
        if ($format === 'pdf' && ($count = $this->matching($filters)->count()) > self::PDF_ROWS) {
            return redirect()->route('equipment.index', $request->query())
                ->with('err', __('PdfTooLong', ['count' => number_format($count), 'max' => number_format(self::PDF_ROWS)]));
        }

        $report = new EquipmentListReport($this->matching($filters), array_filter([
            __('Search') => $filters['q'],
            __('Branch') => Branch::find($filters['branchId'])?->localized_name,
            __('Department') => Department::find($filters['departmentId'])?->localized_name,
            __('Category') => $filters['category']?->label(),
            __('Status') => $filters['status']?->label(),
        ], filled(...)));

        return app($format === 'pdf' ? PdfExporter::class : XlsxExporter::class)->response($report, ReportFilters::fromRequest($request, [], null));
    }

    public function show(Equipment $equipment): View
    {
        $equipment->load(['department', 'pmPlans', 'commissionedBy', 'maintenanceRequests' => fn ($q) => $q->with('assignedTechnician')->latest(),
            'calibrations' => fn ($q) => $q->with('recordedBy')->orderByDesc('calibrated_at')->orderByDesc('id')]);

        return view('equipment.show', ['equipment' => $equipment, 'quickUrl' => $this->qr->quickRequestUrl($equipment->code)]);
    }

    public function qr(Equipment $equipment): Response
    {
        return response($this->qr->svg($this->qr->quickRequestUrl($equipment->code)), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function labels(Request $request): View
    {
        $ids = array_filter(array_map(intval(...), Arr::wrap($request->input('ids', $request->input('id')))));
        $filters = $this->filters($request);
        $equipment = ($ids !== [] ? Equipment::with('department')->whereKey($ids) : $this->matching($filters))
            ->reorder()->orderByRaw('label_printed_at is not null')->orderBy('code')
            ->paginate(self::LABELS_PER_PAGE)->withQueryString();

        $departmentOrder = Department::remembered()->pluck('id')->flip();
        $urls = $equipment->mapWithKeys(fn (Equipment $e) => [$e->id => $this->qr->quickRequestUrl($e->code)]);

        return view('equipment.labels', [
            'equipment' => $equipment,
            'departments' => $equipment->hasPages() || $filters['departmentId'] ? Department::choices() : collect(),
            'departmentId' => $filters['departmentId'],
            'groups' => $equipment->getCollection()->groupBy(fn (Equipment $e) => (int) $e->department_id)->sortBy(fn (Collection $group, int $id) => $departmentOrder[$id] ?? PHP_INT_MAX),
            'selectAll' => $ids !== [],
            'urls' => $urls,
            'qrImages' => $urls->map(fn (string $url) => 'data:image/svg+xml;base64,'.base64_encode($this->qr->svg($url))),
        ]);
    }

    public function markLabelsPrinted(Request $request): JsonResponse
    {
        $data = $request->validate([
            'labels' => ['required', 'array'],
            'labels.*.id' => ['required', 'integer'],
            'labels.*.code' => ['required', 'string'],
        ]);

        $printedCodes = collect($data['labels'])->pluck('code', 'id');
        $ids = Equipment::query()->whereKey($printedCodes->keys())->get(['id', 'code'])
            ->filter(fn (Equipment $e) => $printedCodes[$e->id] === $e->code)
            ->modelKeys();

        $count = Equipment::query()->whereKey($ids)->update(['label_printed_at' => now()]);
        Equipment::announceChanges($ids);
        ActivityLog::record('labels_printed', null, $count.' '.__('LabelsCount'));

        return response()->json(['printed' => $count, 'ids' => $ids, 'date' => now()->format('Y-m-d')]);
    }

    public function create(): View
    {
        return view('equipment.form', [
            'equipment' => new Equipment(['status' => EquipmentStatus::Working, 'category' => EquipmentCategory::Refrigeration]),
            'nextCode' => Equipment::nextNumber(),
            'departments' => Department::choices(),
        ]);
    }

    public function store(EquipmentRequest $request): RedirectResponse
    {
        $data = [...$request->equipmentData(), ...$request->uploads($this->files)];
        $equipment = DB::transaction(fn () => Equipment::create($data));

        return $this->saved('equipment_created', $equipment);
    }

    public function edit(Equipment $equipment): View
    {
        return view('equipment.form', [
            'equipment' => $equipment,
            'departments' => Department::choices($equipment->department_id),
        ]);
    }

    public function update(EquipmentRequest $request, Equipment $equipment): RedirectResponse
    {
        $equipment->fill([...$request->equipmentData(), ...$request->uploads($this->files)]);
        if ($equipment->isDirty('code')) {
            $equipment->label_printed_at = null;
        }
        $equipment->save();

        return $this->saved('equipment_updated', $equipment);
    }

    public function calibrate(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'calibrated_at' => ['required', 'date', 'before_or_equal:'.today()->toDateString()],
            'next_due_date' => [Rule::requiredIf(! $equipment->calibration_interval_days && $request->input('result') !== CalibrationResult::Fail->value), 'nullable', 'date', 'after:calibrated_at'],
            'result' => ['required', Rule::enum(CalibrationResult::class)],
            'provider' => ['nullable', 'string', 'max:200'],
            'certificate_number' => ['nullable', 'string', 'max:100'],
            'certificate' => ['nullable', ...FileUploadService::rules()],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $calibratedAt = Carbon::parse($data['calibrated_at']);
        $nextDue = match (true) {
            isset($data['next_due_date']) => Carbon::parse($data['next_due_date']),
            $data['result'] === CalibrationResult::Fail->value => $calibratedAt,
            default => $calibratedAt->copy()->addDays($equipment->calibration_interval_days),
        };
        $certificateUrl = $this->files->url($request->file('certificate'), 'calibration');

        DB::transaction(function () use ($request, $equipment, $data, $calibratedAt, $nextDue, $certificateUrl) {
            $equipment->calibrations()->create([
                ...Arr::except($data, 'certificate'),
                'next_due_date' => $nextDue,
                'certificate_url' => $certificateUrl,
                'recorded_by_id' => $request->user()->id,
            ]);
            if ($equipment->last_calibration_date === null || $calibratedAt->gte($equipment->last_calibration_date)) {
                $equipment->update(Arr::whereNotNull([
                    'is_measuring_device' => true,
                    'last_calibration_date' => $calibratedAt,
                    'next_calibration_date' => $nextDue,
                    'calibration_provider' => $data['provider'] ?? null,
                    'calibration_certificate_url' => $certificateUrl,
                ]));
            }
        });
        ActivityLog::record('equipment_calibrated', $equipment, $equipment->code.' — '.$data['result'].' → '.$nextDue->toDateString());

        return redirect()->route('equipment.show', $equipment)->with('ok', __('CalibrationRecorded'));
    }

    public function commission(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_unless($equipment->requiresCommissioning(), 404);
        $data = $request->validate(['commissioning_notes' => ['required', 'string', 'max:2000']]);

        if (! $equipment->hasCommissioningDocuments()) {
            throw ValidationException::withMessages(['commissioning_notes' => __('Error_CommissioningDocs')]);
        }

        $equipment->update([
            ...$data,
            'commissioned_at' => now(),
            'commissioned_by_id' => $request->user()->id,
            'status' => EquipmentStatus::Working,
        ]);
        ActivityLog::record('equipment_commissioned', $equipment, $equipment->code.' — '.$equipment->name);

        return redirect()->route('equipment.show', $equipment)->with('ok', __('EquipmentCommissioned'));
    }

    public function destroy(Equipment $equipment): RedirectResponse
    {
        if ($equipment->maintenanceRequests()->exists()) {
            return redirect()->route('equipment.show', $equipment)->with('err', __('Error_HasRequests'));
        }

        ActivityLog::record('equipment_deleted', null, $equipment->code.' — '.$equipment->name);
        $equipment->delete();

        return redirect()->route('equipment.index')->with('ok', __('Deleted'));
    }

    private function saved(string $action, Equipment $equipment): RedirectResponse
    {
        ActivityLog::record($action, $equipment, $equipment->code.' — '.$equipment->name);

        return redirect()->route('equipment.show', $equipment)->with('ok', __('Saved'));
    }

    /** @return array{category: ?EquipmentCategory, status: ?EquipmentStatus, q: string, departmentId: ?int, branchId: ?int} */
    private function filters(Request $request): array
    {
        return [
            'category' => EquipmentCategory::tryFrom(Input::text($request, 'category')),
            'status' => EquipmentStatus::tryFrom(Input::text($request, 'status')),
            'q' => Input::text($request, 'q'),
            'departmentId' => Input::id($request, 'department_id'),
            'branchId' => Branch::isMulti() ? Input::id($request, 'branch_id') : null,
        ];
    }

    /**
     * @param  array{category: ?EquipmentCategory, status: ?EquipmentStatus, q: string, departmentId: ?int, branchId: ?int}  $filters
     * @return Builder<Equipment>
     */
    private function matching(array $filters): Builder
    {
        return Equipment::with('department')->inBranch($filters['branchId'])
            ->when($filters['departmentId'], fn (Builder $query, int $id) => $query->where('department_id', $id))
            ->when($filters['category'], fn (Builder $query, EquipmentCategory $category) => $query->where('category', $category))
            ->when($filters['status'], fn (Builder $query, EquipmentStatus $status) => $query->where('status', $status))
            ->when($filters['q'] !== '', fn (Builder $query) => $query->whereAny(['name', 'code', 'serial_number'], 'like', "%{$filters['q']}%"))
            ->orderBy('code');
    }
}
