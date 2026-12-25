<?php

namespace Tests\Feature;

use App\Enums\PurchaseRequestStatus;
use App\Enums\RequestStatus;
use App\Models\Checklist;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    /** @return array<string, array{class-string|null, string, string, list<string>, string}> */
    public static function editForms(): array
    {
        return [
            'equipment' => [Equipment::class, 'equipment.edit', 'equipment.update', ['food_contact', 'is_critical', 'hygienic_design', 'is_measuring_device', 'has_warranty'], 'name'],
            'preventive plan' => [PreventiveMaintenancePlan::class, 'pm.edit', 'pm.update', ['is_active'], 'frequency_days'],
            'spare part' => [SparePart::class, 'parts.edit', 'parts.update', ['is_food_grade'], 'name'],
            'request' => [MaintenanceRequest::class, 'requests.edit', 'requests.update', ['food_safety_impact'], 'description'],
            'general settings' => [null, 'settings.index', 'settings.update', ['auto_assign', 'escalate_overdue'], 'backup_keep'],
        ];
    }

    /**
     * @param  class-string|null  $model
     * @param  list<string>  $flags
     */
    #[DataProvider('editForms')]
    public function test_boxes_the_user_unticked_stay_unticked_after_a_validation_error(?string $model, string $page, string $action, array $flags, string $invalidField): void
    {
        $this->actingAs($this->user('admin'));
        $record = match ($model) {
            null => null,
            MaintenanceRequest::class => $this->requestOn('EQ-POS-001'),
            default => $model::query()->firstOrFail(),
        };
        if ($record === null) {
            Setting::set(Setting::AUTO_ASSIGN, '1');
            Setting::set(Setting::ESCALATE_OVERDUE, '1');
        } else {
            $record->forceFill(array_fill_keys($flags, true))->save();
        }
        $url = route($page, $record);
        $page = (string) $this->get($url)->assertOk()->getContent();
        $form = $this->formIn($page, route($action, $record));
        foreach ($flags as $flag) {
            $this->assertSame('1', $form[$flag] ?? null, "{$flag} starts ticked");
        }

        $unticked = $this->formIn($page, route($action, $record), $flags);
        $afterError = $this->formIn($this->rejectedPage($url, route($action, $record), [...$unticked, $invalidField => '']), route($action, $record));
        foreach ($flags as $flag) {
            $this->assertNotSame('1', $afterError[$flag] ?? null, "{$flag} was unticked by the user");
        }
    }

    /** @return array<string, array{class-string|null, string, string, string, string}> */
    public static function tickLists(): array
    {
        return [
            'group permissions' => [UserGroup::class, 'groups.edit', 'groups.update', 'permissions[]', 'name_ar'],
            'user groups' => [User::class, 'users.edit', 'users.update', 'groups[]', 'full_name'],
            'dashboard sections' => [null, 'settings.index', 'settings.update', 'dashboard_widgets[]', 'backup_keep'],
        ];
    }

    /** @param  class-string|null  $model */
    #[DataProvider('tickLists')]
    public function test_a_list_with_every_box_unticked_stays_empty_after_a_validation_error(?string $model, string $page, string $action, string $list, string $invalidField): void
    {
        $this->actingAs($this->user('admin'));
        $record = match ($model) {
            null => null,
            User::class => $this->user('coord'),
            default => $model::query()->whereHas('permissions')->firstOrFail(),
        };
        $url = route($page, $record);
        $ticked = '//input[@name="'.$list.'" and @checked]';
        $html = (string) $this->get($url)->assertOk()->getContent();
        $this->assertNotCount(0, $this->xpath($html)->query($ticked), 'the list starts with ticked boxes');

        $unticked = $this->formIn($html, route($action, $record), [$list]);
        $afterError = $this->rejectedPage($url, route($action, $record), [...$unticked, $invalidField => '']);

        $this->assertCount(0, $this->xpath($afterError)->query($ticked));
    }

    public function test_completion_form_keeps_everything_the_technician_entered_after_an_error(): void
    {
        $plan = PreventiveMaintenancePlan::query()->with('checklist.items')->firstOrFail();
        $mr = $this->requestOn('EQ-FRZ-001');
        $mr->forceFill(['preventive_maintenance_plan_id' => $plan->id, 'status' => RequestStatus::InProgress, 'assigned_technician_id' => $this->user('tech1')->id])->save();
        [$first, $second] = $plan->checklist->items->all();
        [$gasket, $thermostat] = SparePart::query()->where('is_food_grade', true)->orderBy('id')->get()->all();
        $url = route('requests.show', $mr);

        $page = $this->actingAs($this->user('tech1'))->rejectedPage($url, route('requests.complete', $mr), [
            'check' => [$first->id => '1'],
            'check_note' => [$first->id => 'gasket worn', $second->id => 'not reachable'],
            'parts' => [
                0 => ['spare_part_id' => $gasket->id, 'quantity' => 2],
                3 => ['spare_part_id' => $thermostat->id, 'quantity' => 1],
            ],
            'is_temporary_repair' => '1',
            'technician_notes' => 'call the vendor',
        ]);

        $form = $this->formIn($page, route('requests.complete', $mr));
        $this->assertSame('1', $form['check'][$first->id] ?? null);
        $this->assertArrayNotHasKey($second->id, $form['check']);
        $this->assertSame([$first->id => 'gasket worn', $second->id => 'not reachable'], array_intersect_key($form['check_note'], [$first->id => 1, $second->id => 1]));
        $this->assertSame([[(string) $gasket->id, '2'], [(string) $thermostat->id, '1']], array_map(fn (array $line) => [$line['spare_part_id'], $line['quantity']], array_values($form['parts'])));
        $this->assertSame('1', $form['is_temporary_repair']);
        $this->assertCount(1, $this->xpath($page)->query('//details[@open]//input[starts-with(@value, "'.$gasket->name.' — ")]'));
    }

    public function test_an_error_is_listed_once_at_the_top_of_the_form(): void
    {
        $approved = PurchaseRequest::query()->create(['created_by_id' => $this->user('coord')->id, 'status' => PurchaseRequestStatus::Approved, 'reason' => 'stock']);
        $forms = [
            ['employee', route('quick.general'), route('quick.general.store')],
            ['employee', route('quick.show', 'EQ-POS-001'), route('quick.store', 'EQ-POS-001')],
            ['coord', route('purchases.create'), route('purchases.store')],
            ['coord', route('purchases.receive', $approved), route('purchases.receive.store', $approved)],
        ];

        foreach ($forms as [$username, $page, $action]) {
            $html = $this->actingAs($this->user($username))->rejectedPage($page, $action, []);
            $this->assertCount(1, $this->xpath($html)->query('//*[contains(@class, "alert-danger")]'), $page);
        }
    }

    public function test_bulk_selection_on_the_request_list_belongs_to_the_bulk_form(): void
    {
        $mr = $this->requestOn('EQ-POS-001');

        $html = $this->actingAs($this->user('coord'))->get(route('requests.index'))->assertOk()->getContent();

        $this->assertCount(1, $this->xpath($html)->query('//input[@type="checkbox" and @name="ids[]" and @form="bulkForm" and @value="'.$mr->id.'"]'));
    }

    public function test_a_refused_note_returns_only_to_the_form_it_was_typed_in(): void
    {
        $mr = $this->requestOn('EQ-POS-001');
        $url = route('requests.show', $mr);
        $forms = ['assign', 'comment', 'cancel'];
        $this->actingAs($this->user('coord'));

        foreach ($forms as $sent) {
            $action = route('requests.'.$sent, $mr);
            $fields = $this->formIn((string) $this->get($url)->assertOk()->getContent(), $action);
            $html = $this->rejectedPage($url, $action, [...$fields, 'technician_id' => $this->user('tech1')->id, 'note' => str_repeat('n', 1001)]);

            foreach ($forms as $form) {
                $note = $this->formIn($html, route('requests.'.$form, $mr))['note'];
                $this->assertSame($form === $sent ? 1001 : 0, strlen($note), "{$sent} refused, {$form} form");
            }
            $this->assertCount($sent === 'cancel' ? 1 : 0, $this->xpath($html)->query('//form[@id="cancelForm" and contains(@class, "show")]'));
        }
    }

    public function test_a_refused_calibration_certificate_leaves_the_calibration_form_open(): void
    {
        $equipment = Equipment::where('code', 'EQ-FRZ-001')->firstOrFail();
        $action = route('equipment.calibrate', $equipment);

        $html = $this->actingAs($this->user('coord'))->rejectedPage(route('equipment.show', $equipment), $action, [
            'calibrated_at' => today()->toDateString(), 'result' => 'Pass', 'certificate' => UploadedFile::fake()->create('certificate.zip', 5),
        ]);

        $this->assertCount(1, $this->xpath($html)->query('//details[@open]//form[@action="'.$action.'"]'));
    }

    public function test_checklist_forms_keep_what_was_typed_after_an_error(): void
    {
        $this->actingAs($this->user('admin'));
        $checklist = Checklist::query()->firstOrFail();

        $create = $this->rejectedPage(route('checklists.index'), route('checklists.store'), ['name_en' => 'Fryer check', 'name_ar' => ' ', 'category' => 'Refrigeration']);
        $addItem = $this->rejectedPage(route('checklists.edit', $checklist), route('checklists.items.store', $checklist), ['text_en' => 'Check the seal', 'text_ar' => ' ']);

        $fields = $this->formIn($create, route('checklists.store'));
        $this->assertSame(['Fryer check', 'Refrigeration'], [$fields['name_en'], $fields['category']]);
        $this->assertSame('Check the seal', $this->formIn($addItem, route('checklists.items.store', $checklist))['text_en']);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function requestOn(string $code): MaintenanceRequest
    {
        $current = auth()->user();
        $this->actingAs($this->user('employee'))->post(route('quick.store', $code), ['description' => 'Not working'])->assertRedirect();
        if ($current !== null) {
            $this->actingAs($current);
        }

        return MaintenanceRequest::query()->latest('id')->firstOrFail();
    }

    /**
     * The page the browser shows after the server refused the submitted form.
     *
     * @param  array<string, mixed>  $fields
     */
    private function rejectedPage(string $page, string $action, array $fields): string
    {
        $html = (string) $this->from($page)->followingRedirects()->post($action, $fields)->assertOk()->getContent();
        $this->assertNotCount(0, $this->xpath($html)->query('//*[contains(@class, "alert-danger")]'), "{$page} shows the error");

        return $html;
    }

    private function xpath(string $html): DOMXPath
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    /**
     * The fields a browser would send for the form with this action, after unticking the given boxes.
     *
     * @param  list<string>  $untick
     * @return array<string, mixed>
     */
    private function formIn(string $html, string $action, array $untick = []): array
    {
        $xpath = $this->xpath($html);
        $pairs = [];
        foreach ($xpath->query('//form[@action="'.$action.'"]//*[self::input or self::select or self::textarea][@name and not(@disabled)]') as $field) {
            /** @var DOMElement $field */
            $name = $field->getAttribute('name');
            $isTickable = in_array($field->getAttribute('type'), ['checkbox', 'radio'], true);
            if ($field->getAttribute('type') === 'file' || ($isTickable && (! $field->hasAttribute('checked') || in_array($name, $untick, true)))) {
                continue;
            }
            $value = match ($field->tagName) {
                'select' => ($xpath->query('.//option[@selected]', $field)->item(0) ?? $xpath->query('.//option', $field)->item(0))?->getAttribute('value') ?? '',
                'textarea' => $field->textContent,
                default => $field->getAttribute('value'),
            };
            $pairs[] = urlencode($name).'='.urlencode($value);
        }
        parse_str(implode('&', $pairs), $fields);

        return $fields;
    }
}
