<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessProductImport;
use App\Models\ProductImport;
use App\Services\Catalogue\CatalogueImportService;
use App\Services\Catalogue\ProductCsvParser;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function __construct(private readonly CatalogueImportService $imports) {}

    public function index(Request $request): Response
    {
        $imports = ProductImport::query()
            ->with('user:id,name')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (ProductImport $import): array => $this->importRow($import));

        $selectedId = $request->query('import');
        $selected = $selectedId !== null && is_numeric($selectedId)
            ? ProductImport::query()->with('user:id,name')->find((int) $selectedId)
            : null;

        $selectedPayload = null;

        if ($selected !== null) {
            $selectedPayload = [
                ...$this->importRow($selected),
                'errors' => $selected->errors()->limit(100)->get()->map(fn ($error): array => [
                    'id' => $error->id,
                    'row_number' => $error->row_number,
                    'column_name' => $error->column_name,
                    'message' => $error->message,
                    'severity' => $error->severity,
                ])->all(),
                'sample_products' => $this->imports->previewGroups($selected, 8),
            ];
        }

        return Inertia::render('admin/imports/index', [
            'imports' => $imports,
            'selected_import' => $selectedPayload,
            'modes' => [
                ['value' => ProductImport::MODE_CREATE_ONLY, 'label' => 'Create new products only'],
                ['value' => ProductImport::MODE_UPSERT, 'label' => 'Create new or update existing (upsert)'],
            ],
            'columns' => ProductCsvParser::COLUMNS,
            'template_url' => route('admin.imports.template'),
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'mode' => ['required', Rule::in([ProductImport::MODE_CREATE_ONLY, ProductImport::MODE_UPSERT])],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, ['csv', 'txt'], true)) {
            return back()->withErrors(['file' => 'Upload a .csv file.']);
        }

        $import = $this->imports->preview($file, $validated['mode'], $request->user()?->id);

        $message = $import->status === ProductImport::STATUS_INVALID
            ? 'The file was checked and needs attention before it can be imported.'
            : 'Preview ready. Review the summary below and run the import when you are happy.';

        return redirect()
            ->route('admin.imports.index', ['import' => $import->id])
            ->with($import->status === ProductImport::STATUS_INVALID ? 'warning' : 'success', $message);
    }

    public function run(ProductImport $import): RedirectResponse
    {
        if (! $import->isRunnable()) {
            return back()->with('error', 'This import has already been run or could not be validated.');
        }

        $import->update(['status' => ProductImport::STATUS_QUEUED]);
        ProcessProductImport::dispatch($import->id);
        $import->refresh();

        $finished = in_array($import->status, [
            ProductImport::STATUS_COMPLETED,
            ProductImport::STATUS_COMPLETED_WITH_ERRORS,
            ProductImport::STATUS_FAILED,
            ProductImport::STATUS_INVALID,
        ], true);

        return redirect()
            ->route('admin.imports.index', ['import' => $import->id])
            ->with(
                $import->status === ProductImport::STATUS_FAILED ? 'error' : 'success',
                $finished ? 'Import finished.' : 'Import queued. It will process in the background.',
            );
    }

    public function template(): StreamedResponse
    {
        $contents = app(ProductCsvParser::class)->template();

        return response()->streamDownload(function () use ($contents): void {
            echo $contents;
        }, 'vape-circuit-product-import-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function errors(ProductImport $import): StreamedResponse
    {
        $errors = $import->errors()->get();

        return response()->streamDownload(function () use ($errors): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['row_number', 'column_name', 'severity', 'message'], ',', '"', '');

            foreach ($errors as $error) {
                fputcsv($out, [
                    $error->row_number,
                    $this->safeCsvCell($error->column_name),
                    $this->safeCsvCell($error->severity),
                    $this->safeCsvCell($error->message),
                ], ',', '"', '');
            }

            fclose($out);
        }, "import-{$import->id}-errors.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function importRow(ProductImport $import): array
    {
        return [
            'id' => $import->id,
            'filename' => $import->filename,
            'mode' => $import->mode,
            'status' => $import->status,
            'total_rows' => $import->total_rows,
            'product_count' => $import->product_count,
            'created_count' => $import->created_count,
            'updated_count' => $import->updated_count,
            'failed_count' => $import->failed_count,
            'errors_count' => $import->errors_count,
            'can_run' => $import->isRunnable(),
            'user' => $import->user?->name,
            'created_at' => $import->created_at?->toDateTimeString(),
            'finished_at' => $import->finished_at?->toDateTimeString(),
            'error_report_url' => $import->errors_count > 0 ? route('admin.imports.errors', $import) : null,
        ];
    }

    private function safeCsvCell(?string $value): string
    {
        if ($value === null || $value === '') {
            return (string) $value;
        }

        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
