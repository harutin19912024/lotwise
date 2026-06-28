<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LotCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin CSV import. Provider-agnostic loader for an auction-lot export mapped to
 * our schema. Only use with data you're authorized to ingest (see D-014).
 */
class ImportController extends Controller
{
    public function form(): View
    {
        return view('admin.import', ['result' => session('import_result')]);
    }

    public function import(Request $request, LotCsvImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel', 'max:20480'],
            'source' => ['nullable', 'string', 'max:40'],
        ]);

        $source = trim($request->string('source')->toString()) ?: 'import';
        $result = $importer->import($request->file('file')->getRealPath(), $source);

        return redirect()
            ->route('admin.import')
            ->with('import_result', $result + ['source' => $source]);
    }
}
