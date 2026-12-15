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

        .main {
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
    <main class="main">
        <div class="qr-box">
            <img src="{{ $qrPngDataUrl }}" alt="Kode QR nasabah" class="qr-image">
        </div>
    </main>

    <footer class="footer">
        {{ $footerText }}
    </footer>
</body>

</html>