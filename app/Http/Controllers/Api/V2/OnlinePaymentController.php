<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Api\V2\Controller;
use Illuminate\Http\Request;

class OnlinePaymentController extends Controller
{
    public  function init(Request $request)
    {
        $option = (string) $request->payment_option;
        abort_unless(preg_match('/^[a-z_]+$/', $option), 404);
        $directory = __NAMESPACE__ . '\\' . str_replace(' ', '', ucwords(str_replace('_payment', ' ', $option))) . "Controller";
        abort_unless(class_exists($directory) && method_exists($directory, 'pay'), 404);
        
        return (new $directory)->pay($request);
    }
    public  function paymentSuccess(Request $request)
    {
        // Used to mark orders paid / credit wallets straight from URL parameters with no
        // verification. Gateways now complete payments themselves after verifying them.
        return $this->failed(translate('Payment Failed'));
    }

    public  function paymentFailed()
    {
        return $this->failed(session('errors'));
    }

    function paymentDone(){
        return $this->success("Payment Done");
    }
}
