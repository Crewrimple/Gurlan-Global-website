<?php

namespace App\Http\Controllers;

use App\Services\Security\ImageCaptcha;
use Illuminate\Http\Response;

class CaptchaController extends Controller
{
    public function __invoke(ImageCaptcha $captcha): Response
    {
        $png = $captcha->render($captcha->issue());

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($png),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
