<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Lembar QR Nasabah Massal</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0mm 0mm 0mm 0mm;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            color: #111827;
            font-size: 9pt;
            line-height: 1.4;
        }

        .header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
        }

        .header-logo {
            height: 7mm;
            width: auto;
            vertical-align: middle;
        }

        .header-name {
            margin-left: 3mm;
            font-size: 11pt;
            font-weight: bold;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            vertical-align: middle;
        }

        .sheet {
            width: 174mm;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 6.5mm 0 6.5mm;
        }

        .card-cell {
            width: 54mm;
            height: 54mm;
            padding: 0;
            vertical-align: top;
        }

        .spacer-x {
            width: 3mm;
            padding: 0;
        }

        .spacer-y {
            height: 3mm;
        }

        .spacer-y td {
            height: 3mm;
            padding: 0;
        }

        .cut-guide {
            box-sizing: border-box;
            width: 54mm;
            height: 54mm;
            padding-top: 4mm;
            padding-left: 3.1mm;
            padding-right: 0;
            padding-bottom: 0;
            border: 0.75pt dashed #9ca3af;
        }

        .qr-image {
            display: block;
            width: 48mm;
            height: 48mm;
            margin: 0;
        }

        .footer {
            position: fixed;
            right: 0;
            bottom: 0;
            left: 0;
            border-top: 0.5pt solid #e5e7eb;
            padding-top: 3mm;
            color: #4b5563;
            font-size: 7.5pt;
            text-align: center;
        }
    </style>
</head>

<body>

    <main>
        @foreach ($chunks as $chunk)
            <table class="sheet" @if (!$loop->last) style="page-break-after: always;" @endif>
                @foreach (array_chunk($chunk, 3) as $rowIndex => $row)
                    @if ($rowIndex > 0)
                        <tr class="spacer-y">
                            <td colspan="5"></td>
                        </tr>
                    @endif
                    <tr>
                        @foreach ($row as $columnIndex => $qrPngData)
                            <td class="card-cell">
                                <p>{{ $qrPngData['cif'] }}</p>
                                <div class="cut-guide">
                                    <img src="{{ $qrPngData['qrPngDataUrl'] }}" alt="Kode QR nasabah" class="qr-image">
                                </div>
                            </td>
                            @if ($columnIndex < 2)
                                <td class="spacer-x"></td>
                            @endif
                        @endforeach
                        @for ($column = count($row); $column < 3; $column++)
                            <td class="card-cell"></td>
                            @if ($column < 2)
                                <td class="spacer-x"></td>
                            @endif
                        @endfor
                    </tr>
                @endforeach
            </table>
        @endforeach
    </main>
</body>

</html>