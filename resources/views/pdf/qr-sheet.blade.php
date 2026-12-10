<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Lembar QR Nasabah</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 15mm;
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
            width: 100%;
            border-bottom: 1.5pt solid #ff8a00;
            padding-bottom: 3.5mm;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-logo-cell {
            width: 42mm;
            padding: 0;
            vertical-align: middle;
        }

        .header-logo {
            display: block;
            height: 12mm;
            width: auto;
        }

        .header-name-cell {
            padding-left: 4mm;
            vertical-align: middle;
        }

        .bank-name {
            color: #c8000a;
            font-size: 13pt;
            font-weight: bold;
            letter-spacing: 0.04em;
            line-height: 1.2;
        }

        .main {
            padding-top: 8mm;
            text-align: left;
        }

        .qr-cut-guide {
            box-sizing: content-box;
            width: 60mm;
            padding: 3mm;
            border: 0.75pt dashed #9ca3af;
        }

        .qr-box {
            width: 60mm;
            height: 60mm;
            margin: 0;
        }

        .qr-image {
            display: block;
            height: 60mm;
            width: 60mm;
        }

        .instruction {
            width: 130mm;
            margin: 8mm 0 0;
            color: #1f2937;
            font-size: 10pt;
            line-height: 1.5;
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
    <header class="header">
        <table class="header-table" role="presentation">
            <tr>
                <td class="header-logo-cell">
                    <img src="{{ $logoDataUri }}" alt="" class="header-logo">
                </td>
                <td class="header-name-cell">
                    <span class="bank-name">{{ $bankName }}</span>
                </td>
            </tr>
        </table>
    </header>

    <main class="main">
        <div class="qr-cut-guide">
            <div class="qr-box">
                <img src="{{ $qrPngDataUrl }}" alt="Kode QR nasabah" class="qr-image">
            </div>
        </div>

        <p class="instruction">
            Pindai kode QR ini pada mesin slip transaksi di lobi.
        </p>
    </main>

    <footer class="footer">
        {{ $footerText }}
    </footer>
</body>

</html>
