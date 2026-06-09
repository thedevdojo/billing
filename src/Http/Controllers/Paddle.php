<?php

namespace Devdojo\Billing\Http\Controllers;

use Devdojo\Billing\Support\Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;

class Paddle extends Controller
{
    public function invoice($transactionId): RedirectResponse
    {
        $paddle_url = (Config::paddle('env') == 'sandbox') ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';

        $response = Http::withToken(Config::paddle('api_key'))->get($paddle_url.'/transactions/'.$transactionId.'/invoice');
        $invoice = json_decode($response->body());

        // redirect user to the invoice download URL
        return redirect()->to($invoice->data->url);
    }
}
