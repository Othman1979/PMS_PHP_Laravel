<?php

namespace App\Http\Controllers\Equipment;

use App\Http\Controllers\Controller;
use App\Reports\Export\XlsxExporter;
use App\Services\Equipment\EquipmentImporter;
use App\Services\Equipment\ImportTemplate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquipmentImportController extends Controller
{
    private const SESSION = 'equipment_import_rows';

    public function template(ImportTemplate $template): StreamedResponse
    {
        $writer = new Xlsx($template->build());

        return response()->streamDownload(fn () => $writer->save('php://output'), 'equipment-import-template-'.app()->getLocale().'.xlsx',
            ['Content-Type' => XlsxExporter::CONTENT_TYPE]);
    }

    public function create(): View
    {
        return view('equipment.import.create');
    }

    public function preview(Request $request, EquipmentImporter $importer): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls', 'max:'.config('cmms.upload_max_kb')],
        ], [], ['file' => __('Import_File')]);

        $rows = $importer->parse($request->file('file'));
        if ($rows === []) {
            return back()->withErrors(['file' => __('Import_NoRows')]);
        }
        $request->session()->put(self::SESSION, $rows);
        [$valid, $invalid] = collect($rows)->partition(fn (array $row) => $row['errors'] === []);

        return view('equipment.import.preview', [
            'rows' => $rows,
            'valid' => $valid->where('exists', false)->count(),
            'existing' => $valid->where('exists', true)->count(),
            'invalid' => $invalid->count(),
        ]);
    }

    public function store(Request $request, EquipmentImporter $importer): RedirectResponse
    {
        $rows = $request->session()->pull(self::SESSION, []);
        if ($rows === []) {
            return redirect()->route('equipment.import.create')->withErrors(['file' => __('Import_Expired')]);
        }

        try {
            $done = $importer->import($rows, $request->boolean('update_existing'));
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('equipment.import.create')->withErrors(['file' => __('Error_CodeExists')]);
        }

        return redirect()->route('equipment.index')->with('ok', __('Import_Done', $done));
    }
}
