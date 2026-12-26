<?php

namespace App\Http\Controllers\Stock;

use App\Enums\PurchaseRequestStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\GoodsReceipt;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\Stock\GoodsReceiving;
use App\Services\WebPushService;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseRequestController extends Controller
{
    private const ITEM_RULES = [
        'items' => ['required', 'array', 'max:50'],
        'items.*.spare_part_id' => ['nullable', 'integer', 'exists:spare_parts,id'],
        'items.*.part_name' => ['nullable', 'string', 'max:200'],
        'items.*.part_number' => ['nullable', 'string', 'max:100'],
        'items.*.unit' => ['nullable', 'string', 'max:30'],
        'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        'items.*.notes' => ['nullable', 'string', 'max:500'],
    ];

    public function __construct(private WebPushService $push) {}

    public function index(Request $request): View
    {
        $status = PurchaseRequestStatus::tryFrom(Input::text($request, 'status'));

        return view('purchases.index', [
            'purchases' => PurchaseRequest::with(['createdBy', 'items'])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest()->paginate(30)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function show(PurchaseRequest $purchase): View
    {
        return view('purchases.show', ['pr' => $this->load($purchase)]);
    }

    public function create(): View
    {
        return view('purchases.create', ['parts' => SparePart::query()->toBase()->orderBy('name')->get(['id', 'name', 'part_number', 'unit', 'unit_cost', 'quantity'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            ...self::ITEM_RULES,
            'items.*.quantity' => ['required_with:items.*.part_name', ...self::ITEM_RULES['items.*.quantity']],
            'items.*.estimated_unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $parts = SparePart::query()->whereKey(array_filter(array_column($data['items'], 'spare_part_id')))->get()->keyBy('id');
        $items = $this->filledLines($data['items'])->map(function (array $line) use ($parts) {
            $part = $parts->get($line['spare_part_id'] ?? null);

            return [
                'spare_part_id' => $part?->id,
                'part_name' => $part->name ?? $line['part_name'],
                'part_number' => $line['part_number'] ?? $part?->part_number,
                'unit' => $line['unit'] ?? $part?->unit,
                'quantity' => (int) $line['quantity'],
                'estimated_unit_price' => $line['estimated_unit_price'] ?? 0,
                'notes' => $line['notes'] ?? null,
            ];
        });

        $me = $request->user();
        $purchase = DB::transaction(function () use ($me, $data, $items) {
            $purchase = PurchaseRequest::create([
                'created_by_id' => $me->id,
                'reason' => $data['reason'] ?? null,
                'status' => PurchaseRequestStatus::PendingApproval,
            ]);
            $purchase->items()->createMany($items);

            return $purchase;
        });
        $this->notify(User::activeIds(Role::Admin), $me, $purchase, 'Push_PurchaseNewTitle', $me->full_name.' — '.$this->summary($items));

        return redirect()->route('purchases.show', $purchase)->with('ok', __('Saved'));
    }

    public function approve(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        return $this->decide($request, $purchase, PurchaseRequestStatus::Approved);
    }

    public function reject(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        return $this->decide($request, $purchase, PurchaseRequestStatus::Rejected);
    }

    public function cancel(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->created_by_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $purchase->whileStill(PurchaseRequestStatus::PendingApproval, fn (PurchaseRequest $current) => $current->update(['status' => PurchaseRequestStatus::Cancelled]));

        return redirect()->route('purchases.show', $purchase);
    }

    public function receiveForm(PurchaseRequest $purchase): View|RedirectResponse
    {
        if ($purchase->status !== PurchaseRequestStatus::Approved) {
            return redirect()->route('purchases.show', $purchase);
        }

        return view('purchases.receive', ['pr' => $this->load($purchase)]);
    }

    public function receive(Request $request, PurchaseRequest $purchase, GoodsReceiving $receiving): RedirectResponse
    {
        if ($purchase->status !== PurchaseRequestStatus::Approved) {
            return redirect()->route('purchases.show', $purchase);
        }

        $data = $request->validate([
            'supplier' => ['nullable', 'string', 'max:200'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', ...FileUploadService::rules()],
            ...self::ITEM_RULES,
            'items.*.manufacturer' => ['nullable', 'string', 'max:200'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lines = $this->filledLines($data['items']);
        $me = $request->user();

        $receipt = $receiving->receive($purchase, Arr::except($data, ['items', 'attachment']), $lines, $request->file('attachment'), $me->id);
        if ($receipt === null) {
            return redirect()->route('purchases.show', $purchase);
        }
        $this->notify([$purchase->created_by_id], $me, $purchase, 'Push_PurchaseReceivedTitle', $this->summary($receipt->items));

        return redirect()->route('receipts.show', $receipt)->with('ok', __('Saved'));
    }

    public function receipt(GoodsReceipt $receipt): View
    {
        return view('purchases.receipt', [
            'receipt' => $receipt->load(['receivedBy', 'items', 'purchaseRequest.createdBy', 'purchaseRequest.decisionBy']),
        ]);
    }

    private function decide(Request $request, PurchaseRequest $purchase, PurchaseRequestStatus $decision): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $me = $request->user();
        $decided = $purchase->whileStill(PurchaseRequestStatus::PendingApproval, fn (PurchaseRequest $current) => $current->update([
            'status' => $decision,
            'decision_by_id' => $me->id,
            'decision_at' => now(),
            'decision_note' => $note,
        ]));
        if ($decided === null) {
            return redirect()->route('purchases.show', $purchase);
        }

        ActivityLog::record('purchase_decided', $purchase, $purchase->number.': '.$decision->value);
        $approved = $decision === PurchaseRequestStatus::Approved;
        $this->notify([$purchase->created_by_id, ...($approved ? User::activeIds(Role::Coordinator) : [])], $me, $purchase,
            $approved ? 'Push_PurchaseApprovedTitle' : 'Push_PurchaseRejectedTitle', $note ?? $purchase->reason ?? $purchase->number);

        return redirect()->route('purchases.show', $purchase)->with('ok', __('Saved'));
    }

    /** @param  list<int>  $userIds */
    private function notify(array $userIds, User $sender, PurchaseRequest $purchase, string $titleKey, string $text): void
    {
        $this->push->sendLocalized(array_diff($userIds, [$sender->id]),
            fn () => [__($titleKey).' '.$purchase->number, Str::limit($text, 120)],
            route('purchases.show', $purchase, false), 'purchase-'.$purchase->id);
    }

    /**
     * The lines that name a part and a quantity.
     *
     * @param  array<array-key, array<string, mixed>>  $lines
     * @return Collection<int, array<string, mixed>>
     */
    private function filledLines(array $lines): Collection
    {
        $filled = collect($lines)->filter(fn (array $line) => ($line['quantity'] ?? 0) > 0 && (isset($line['spare_part_id']) || isset($line['part_name'])))->values();
        if ($filled->isEmpty()) {
            throw ValidationException::withMessages(['items' => __('Error_NoItems')]);
        }

        return $filled;
    }

    /** @param  iterable<array{part_name: string, quantity: int}>  $items */
    private function summary(iterable $items): string
    {
        return collect($items)->map(fn ($item) => $item['part_name'].' × '.$item['quantity'])->implode('، ');
    }

    private function load(PurchaseRequest $purchase): PurchaseRequest
    {
        return $purchase->load(['createdBy', 'decisionBy', 'items.sparePart', 'receipts.items', 'receipts.receivedBy']);
    }
}
