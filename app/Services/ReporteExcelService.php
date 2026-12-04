<?php

namespace App\Services;

use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Exportador nativo de libros Microsoft Excel (.xlsx — Office Open XML)
 * basado en ZipArchive + XML estándar. Opera 100% en red local sin paquetes externos.
 */
class ReporteExcelService
{
    /**
     * Genera un archivo .xlsx temporal estilizado y devuelve su ruta absoluta.
     *
     * @param  Collection<int, object>  $registros
     * @param  array<int, string>  $columnasSeleccionadas
     */
    public function generarArchivoXlsx(Collection $registros, array $columnasSeleccionadas, string $titulo = 'REPORTE DE INVENTARIO PATRIMONIAL — ITEL UNJBG'): string
    {
        $tmpDir = storage_path('app/temp_exports');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $rutaArchivo = $tmpDir . DIRECTORY_SEPARATOR . 'reporte_patrimonial_' . date('Ymd_His') . '_' . uniqid() . '.xlsx';

        $zip = new ZipArchive();
        if ($zip->open($rutaArchivo, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo inicializar el contenedor OpenXML (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->xmlContentTypes());
        $zip->addFromString('_rels/.rels', $this->xmlRootRels());
        $zip->addFromString('xl/workbook.xml', $this->xmlWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xmlWorkbookRels());
        $zip->addFromString('xl/styles.xml', $this->xmlStyles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->xmlWorksheet($registros, $columnasSeleccionadas, $titulo));

        $zip->close();

        return $rutaArchivo;
    }

    /**
     * Devuelve la respuesta HTTP de descarga directa del archivo .xlsx autolimpiable.
     *
     * @param  Collection<int, object>  $registros
     * @param  array<int, string>  $columnasSeleccionadas
     */
    public function descargarXlsx(Collection $registros, array $columnasSeleccionadas, ?string $nombreDescarga = null): BinaryFileResponse
    {
        $ruta = $this->generarArchivoXlsx($registros, $columnasSeleccionadas);
        $nombre = $nombreDescarga ?: ('reporte_patrimonial_' . date('Y-m-d') . '.xlsx');

        return response()->download($ruta, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate',
        ])->deleteFileAfterSend(true);
    }

    private function xmlContentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function xmlRootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function xmlWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Inventario ITEL" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function xmlWorkbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function xmlStyles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param  Collection<int, object>  $registros
     * @param  array<int, string>  $columnasSeleccionadas
     */
    private function xmlWorksheet(Collection $registros, array $columnasSeleccionadas, string $titulo): string
    {
        $totalCols = count($columnasSeleccionadas) + 1; // Columna N° + columnas seleccionadas

        $colsXml = '<cols><col min="1" max="1" width="7" customWidth="1"/>';
        foreach ($columnasSeleccionadas as $i => $colName) {
            $colIdx = $i + 2;
            $width = match ($colName) {
                'denominacion', 'ubicacion' => 34,
                'codigo_patrimonial', 'serie', 'modelo' => 20,
                default => 16,
            };
            $colsXml .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $colIdx, $colIdx, $width);
        }
        $colsXml .= '</cols>';

        $rowsXml = [];

        // Fila 1: Título Institucional
        $rowsXml[] = '<row r="1" ht="22" customHeight="1">'
            . $this->celdaTexto(1, 1, $titulo, 1)
            . '</row>';

        // Fila 2: Fecha de generación
        $rowsXml[] = '<row r="2">'
            . $this->celdaTexto(2, 1, 'Fecha de emisión: ' . date('d/m/Y H:i') . ' | Total registros: ' . $registros->count(), 0)
            . '</row>';

        // Fila 4: Encabezados de tabla
        $headerCells = [$this->celdaTexto(4, 1, '#', 2)];
        foreach ($columnasSeleccionadas as $idx => $col) {
            $etiqueta = mb_strtoupper(str_replace('_', ' ', $col), 'UTF-8');
            $headerCells[] = $this->celdaTexto(4, $idx + 2, $etiqueta, 2);
        }
        $rowsXml[] = '<row r="4" ht="18" customHeight="1">' . implode('', $headerCells) . '</row>';

        // Filas 5..N: Datos del inventario
        $rowNum = 5;
        foreach ($registros->values() as $index => $reg) {
            $cells = [$this->celdaNumero($rowNum, 1, $index + 1, 3)];
            foreach ($columnasSeleccionadas as $idx => $col) {
                $valor = (string) ($reg->{$col} ?? '-');
                $cells[] = $this->celdaTexto($rowNum, $idx + 2, $valor !== '' ? $valor : '-', 3);
            }
            $rowsXml[] = '<row r="' . $rowNum . '">' . implode('', $cells) . '</row>';
            $rowNum++;
        }

        $lastColLetter = $this->letraColumna($totalCols);
        $mergeXml = sprintf('<mergeCells count="2"><mergeCell ref="A1:%1$s1"/><mergeCell ref="A2:%1$s2"/></mergeCells>', $lastColLetter);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . '<sheetData>' . implode('', $rowsXml) . '</sheetData>'
            . $mergeXml
            . '</worksheet>';
    }

    private function celdaTexto(int $fila, int $columna, string $valor, int $styleIdx): string
    {
        $ref = $this->letraColumna($columna) . $fila;
        $limpio = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $valor) ?? '';
        $escaped = htmlspecialchars($limpio, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return sprintf('<c r="%s" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>', $ref, $styleIdx, $escaped);
    }

    private function celdaNumero(int $fila, int $columna, int|float $valor, int $styleIdx): string
    {
        $ref = $this->letraColumna($columna) . $fila;

        return sprintf('<c r="%s" s="%d"><v>%s</v></c>', $ref, $styleIdx, $valor);
    }

    private function letraColumna(int $index1Based): string
    {
        $letters = '';
        while ($index1Based > 0) {
            $mod = ($index1Based - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $index1Based = intdiv($index1Based - 1, 26);
        }

        return $letters;
    }
}
