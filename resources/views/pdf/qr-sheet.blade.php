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

    </style>
</head>

<body>
    <main class="main">
        <div class="qr-box">
            <img src="{{ $qrPngDataUrl }}" alt="Kode QR nasabah" class="qr-image">
        </div>
    </main>
</body>

</html>
