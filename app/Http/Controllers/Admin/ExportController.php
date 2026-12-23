<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Exports\AdminTableExportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function __construct(private readonly AdminTableExportService $exports) {}

    public function export(Request $request, string $table): Response|StreamedResponse
    {
        $permission = AdminTableExportService::PERMISSIONS[$table] ?? null;

        abort_if($permission === null, 404);
        abort_unless($request->user()?->can($permission), 403);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $format = in_array($format, ['csv', 'xlsx', 'pdf'], true) ? $format : 'xlsx';
        $data = $this->exports->build($table, $request);
        $filename = $data['filename'].'.'.$format;

        return match ($format) {
            'csv' => $this->csv($data, $filename),
            'pdf' => $this->pdf($data, $filename),
            default => $this->xlsx($data, $filename),
        };
    }

    /**
     * @param  array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}  $data
     */
    private function csv(array $data, string $filename): Response
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $data['headers']);

        foreach ($data['rows'] as $row) {
            fputcsv($handle, array_map(fn ($value): string => $this->text($value), $row));
        }

        rewind($handle);
        $content = stream_get_contents($handle) ?: '';
        fclose($handle);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}  $data
     */
    private function xlsx(array $data, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Str::limit($data['title'], 28, ''));

        $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($data['headers'])));
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', 'VAPE CIRCUIT');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setARGB('FF0B1E35');
        $sheet->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->setCellValue('A2', $data['title'].' · '.($data['meta'][0] ?? ''));
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setARGB('FF6D737E');

        $headerRow = 4;
        foreach ($data['headers'] as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue("{$column}{$headerRow}", $header);
        }

        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0B1E35']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(22);

        $rowIndex = $headerRow + 1;
        foreach ($data['rows'] as $row) {
            foreach ($row as $index => $value) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->setCellValueExplicit(
                    "{$column}{$rowIndex}",
                    $this->text($value),
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
                );
            }
            if (($rowIndex - $headerRow) % 2 === 0) {
                $sheet->getStyle("A{$rowIndex}:{$lastColumn}{$rowIndex}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF4F8FF']],
                ]);
            }
            $rowIndex++;
        }

        $lastRow = max($headerRow, $rowIndex - 1);
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$lastRow}")->applyFromArray([
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFE5EBF6']],
            ],
            'font' => ['size' => 10, 'color' => ['argb' => 'FF0B1E35']],
        ]);

        for ($index = 1; $index <= count($data['headers']); $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }

        $sheet->freezePane('A'.($headerRow + 1));

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}  $data
     */
    private function pdf(array $data, string $filename): Response
    {
        $pdf = Pdf::loadView('exports.table', [
            'title' => $data['title'],
            'headers' => $data['headers'],
            'rows' => $data['rows'],
            'meta' => $data['meta'][0] ?? '',
            'generatedAt' => now()->format('j M Y, g:ia'),
        ])->setPaper('a4', count($data['headers']) > 6 ? 'landscape' : 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    private function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }

        return (string) $value;
    }
}
