<?php

namespace App\Http\Controllers\Qr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Qr\QrCreateRequest;
use Illuminate\Http\Request;

class GenerateQrController extends Controller
{

    public function __invoke(QrCreateRequest $request) {}
}
