<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Etiquetas QR de Inventario Patrimonial — ITEL UNJBG</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 16px;
            background: #f8fafc;
            color: #0f172a;
        }
        .toolbar {
            background: #0f172a;
            color: #f8fafc;
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .toolbar-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            background: #2563eb;
            color: #ffffff;
            text-decoration: none;
            border: none;
            padding: 8px 14px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }
        .btn-secondary { background: #334155; }
        .grid-labels {
            width: 100%;
        }
        .label-card {
            display: inline-block;
            vertical-align: top;
            width: 48%;
            margin: 0 1% 10px 0;
            background: #ffffff;
            border: 1.5px solid #1e293b;
            border-radius: 8px;
            padding: 8px 10px;
            page-break-inside: avoid;
        }
        .label-table {
            width: 100%;
            border-collapse: collapse;
        }
        .label-table td {
            vertical-align: middle;
            padding: 0;
        }
        .qr-cell {
            width: 118px;
            text-align: center;
            padding-right: 10px;
        }
        .inst-header {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1d4ed8;
            letter-spacing: 0.4px;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin-bottom: 4px;
        }
        .asset-code {
            font-family: "Courier New", Courier, monospace;
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            margin: 2px 0;
        }
        .asset-name {
            font-size: 10px;
            font-weight: bold;
            color: #1e293b;
            margin: 2px 0;
        }
        .asset-meta {
            font-size: 9px;
            color: #475569;
            margin-top: 3px;
            line-height: 1.35;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .label-card { border-color: #000000; }
            @page { size: A4 portrait; margin: 10mm; }
        }
    </style>
</head>
<body>

    @if(empty($isPdf))
        <div class="toolbar">
            <div>
                <strong>Generador de Etiquetas QR Patrimoniales (ISO/IEC 18004)</strong>
                <span style="font-size: 12px; color: #94a3b8; margin-left: 8px;">Total etiquetas: {{ count($etiquetas) }}</span>
            </div>
            <div class="toolbar-actions">
                <button type="button" class="btn" onclick="window.print()">🖨️ Imprimir Etiquetas</button>
                <a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['formato' => 'pdf']) }}">📄 Descargar PDF</a>
            </div>
        </div>
    @endif

    <div class="grid-labels">
        @forelse($etiquetas as $et)
            <div class="label-card">
                <table class="label-table">
                    <tr>
                        <td class="qr-cell">
                            @if(!empty($isPdf) && !empty($et->qr_pdf_html))
                                {!! $et->qr_pdf_html !!}
                            @else
                                {!! $et->qr_svg !!}
                            @endif
                        </td>
                        <td>
                            <div class="inst-header">UNJBG • ITEL — Control Patrimonial</div>
                            <div class="asset-code">{{ $et->codigo }}</div>
                            <div class="asset-name">{{ \Illuminate\Support\Str::limit($et->denominacion, 46) }}</div>
                            <div class="asset-meta">
                                <strong>Serie:</strong> {{ \Illuminate\Support\Str::limit($et->serie, 28) }}<br>
                                <strong>Ubic.:</strong> {{ \Illuminate\Support\Str::limit($et->ubicacion, 34) }}
                            </div>
                        </td>
                    </tr>
                </table>
            </div>
        @empty
            <p style="text-align: center; padding: 30px; color: #64748b;">
                No se encontraron activos para generar etiquetas QR con los criterios seleccionados.
            </p>
        @endforelse
    </div>

</body>
</html>
