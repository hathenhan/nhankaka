<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Seo\SeoData;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        // Privacy: only orders placed while logged in carry this customer_id. Guest orders are
        // never attached by phone or e-mail match, the phone number is not verified.
        $orders = $customer->orders()->latest('placed_at')->latest('id')->limit(3)->get();

        return response()
            ->view('account.dashboard', [
                'seo' => SeoData::make()->title('Tài khoản của tôi')->noindex(),
                'customer' => $customer,
                'orders' => $orders,
                'orderCount' => $customer->orders()->count(),
                'address' => $customer->defaultAddress()->first(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
