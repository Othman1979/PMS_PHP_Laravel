<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LookupController extends Controller
{
    private const MODELS = [
        'fault-types' => FaultType::class,
        'fault-causes' => FaultCause::class,
        'repair-actions' => RepairAction::class,
        'postpone-reasons' => PostponeReason::class,
        'priorities' => Priority::class,
    ];

    public function index(): View
    {
        return $this->view('settings.lookup-index', ['items' => $this->model()::query()->withCount('requests')->ordered()->get()]);
    }

    public function create(): View
    {
        return $this->view('settings.lookup-form', ['item' => $this->blank()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->model()::create($this->validated($request, null));

        return $this->done('ok', 'Saved');
    }

    public function edit(int $id): View
    {
        return $this->view('settings.lookup-form', ['item' => $this->model()::query()->findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $item = $this->model()::query()->findOrFail($id);
        $item->update($this->validated($request, $item));

        return $this->done('ok', 'Saved');
    }

    public function destroy(int $id): RedirectResponse
    {
        $item = $this->model()::query()->findOrFail($id);
        if ($item->requests()->exists()) {
            return $this->done('err', 'Error_LookupInUse');
        }
        $item->delete();

        return $this->done('ok', 'Deleted');
    }

    protected function blank(): Model
    {
        return new ($this->model())(['is_active' => true]);
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Model $item): array
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:100'],
            'name_ar' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        return [...$data, 'sort_order' => (int) ($data['sort_order'] ?? 0), 'is_active' => $request->boolean('is_active')];
    }

    private function prefix(): string
    {
        return Str::before(Route::currentRouteName(), '.');
    }

    /** @return class-string<Model> */
    private function model(): string
    {
        return self::MODELS[$this->prefix()];
    }

    /** @param  array<string, mixed>  $data */
    private function view(string $view, array $data): View
    {
        return view($view, [...$data, 'prefix' => $this->prefix(), 'titleKey' => Str::studly($this->prefix())]);
    }

    private function done(string $flash, string $message): RedirectResponse
    {
        return redirect()->route($this->prefix().'.index')->with($flash, $message);
    }
}
