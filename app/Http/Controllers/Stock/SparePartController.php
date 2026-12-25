<?php

namespace App\Http\Controllers\Stock;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseRequestItem;
use App\Models\RequestPartUsed;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Services\FileUploadService;
use App\Services\Stock\StockLedger;
use App\Support\Input;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SparePartController extends Controller
{
    /** The largest number the quantity columns hold. */
    private const MAX_QUANTITY = 2147483647;

    public function __construct(private readonly FileUploadService $files) {}

    public function index(Request $request): View
    {
        $q = Input::text($request, 'q');

        return view('parts.index', [
            'parts' => SparePart::query()
                ->when($q !== '', fn (Builder $query) => $query->whereAny(['name', 'part_number', 'manufacturer'], 'like', "%{$q}%"))
                ->orderBy('name')->orderBy('id')->cursorPaginate(50)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function create(): View
    {
        return view('parts.form', [
            'part' => new SparePart(['quantity' => 0, 'minimum_quantity' => 0, 'unit_cost' => 0]),
            'nextNumber' => SparePart::nextNumber(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $data) {
            $part = SparePart::create([...$data, 'quantity' => 0]);
            $this->move($request, $part, (int) $data['quantity'], ['note' => 'OpeningBalance']);
        });

        return redirect()->route('parts.index')->with('ok', __('Saved'));
    }

    public function edit(SparePart $part): View
    {
        return view('parts.form', ['part' => $part]);
    }

    /** Applies only the difference the user typed, so stock used while the form was open is not put back. */
    public function update(Request $request, SparePart $part): RedirectResponse
    {
        $data = $this->validated($request, $part);

        DB::transaction(function () use ($request, $part, $data) {
            $part = StockLedger::lock($part->id) ?? abort(404);
            $change = $data['quantity'] - ($data['quantity_shown'] ?? $part->quantity);
            $part->update(Arr::except($data, ['quantity', 'quantity_shown']));
            $this->move($request, $part, $change);
        });

        return redirect()->route('parts.index')->with('ok', __('Saved'));
    }

    public function adjust(Request $request, SparePart $part): RedirectResponse
    {
        $delta = (int) $request->validate(['delta' => ['required', 'integer', 'between:-1000,1000']])['delta'];

        DB::transaction(function () use ($request, $part, $delta) {
            $part = StockLedger::lock($part->id) ?? abort(404);
            $movement = $this->move($request, $part, $delta);
            if ($movement !== null) {
                ActivityLog::record('stock_adjusted', $part, sprintf('%s: %+d → %d', $part->name, $movement->quantity, $part->quantity));
            }
        });

        return redirect()->back(fallback: route('parts.index'));
    }

    public function destroy(SparePart $part): RedirectResponse
    {
        $inUse = RequestPartUsed::query()->where('spare_part_id', $part->id)->exists()
            || GoodsReceiptItem::query()->where('spare_part_id', $part->id)->exists()
            || PurchaseRequestItem::query()->where('spare_part_id', $part->id)->exists();
        if ($inUse) {
            return redirect()->back(fallback: route('parts.index'))->with('err', __('Error_InUse'));
        }

        $part->delete();

        return redirect()->back(fallback: route('parts.index'))->with('ok', __('Deleted'));
    }

    public function movements(Request $request): View
    {
        $partId = Input::id($request, 'spare_part_id');
        $type = StockMovementType::tryFrom(Input::text($request, 'type'));
        $from = Input::date($request, 'from');
        $to = Input::date($request, 'to');

        $query = StockMovement::query()
            ->when($partId, fn ($q) => $q->where('spare_part_id', $partId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($from, fn ($q) => $q->where('date', '>=', $from))
            ->when($to, fn ($q) => $q->where('date', '<', $to->addDay()));
        $totals = (clone $query)->selectRaw('type, SUM(ABS(quantity) * unit_cost) as value')->groupBy('type')->pluck('value', 'type');

        return view('parts.movements', [
            'movements' => $query->detailed()->take(500)->toBase()->get(),
            'departments' => Department::remembered()->pluck('localized_name', 'id'),
            'parts' => SparePart::query()->orderBy('name')->pluck('name', 'id'),
            'part' => $partId ? SparePart::find($partId) : null,
            'partId' => $partId,
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'totalReceived' => (float) ($totals[StockMovementType::Receipt->value] ?? 0),
            'totalIssued' => (float) ($totals[StockMovementType::Issue->value] ?? 0),
        ]);
    }

    /**
     * Stock never goes below zero, so a larger decrease takes only what is left.
     *
     * @param  array<string, mixed>  $details
     */
    private function move(Request $request, SparePart $part, int $change, array $details = []): ?StockMovement
    {
        $change = max($change, -$part->quantity);

        return $change === 0 ? null : StockLedger::move($part, $change, StockMovementType::Adjustment, $request->user()->id, $details);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SparePart $part = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200', ...($request->input('name') === $part?->name ? [] : [Rule::unique('spare_parts', 'name')->ignore($part)])],
            'part_number' => ['nullable', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:200'],
            'unit' => ['nullable', 'string', 'max:30'],
            'quantity' => ['required', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'quantity_shown' => ['nullable', 'integer'],
            'minimum_quantity' => ['required', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'food_grade_certificate' => ['nullable', ...FileUploadService::rules()],
        ], [], ['food_grade_certificate' => __('FoodGradeCertificate')]);
        $certificateUrl = $this->files->url($request->file('food_grade_certificate'), 'food-grade');

        return [
            ...Arr::except($data, 'food_grade_certificate'),
            'is_food_grade' => $request->boolean('is_food_grade'),
            ...($certificateUrl === null ? [] : ['food_grade_certificate_url' => $certificateUrl]),
        ];
    }
}
