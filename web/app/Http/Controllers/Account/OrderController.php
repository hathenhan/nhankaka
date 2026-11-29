<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        // Privacy: only orders placed while logged in (orders.customer_id). Guest orders are never
        // attached to a new account by phone or e-mail match: the phone is not verified, so that
        // would show somebody else's orders to whoever registers with their number.
        $orders = $customer->orders()
            ->withCount('items')
            ->latest('placed_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return response()
            ->view('account.orders.index', [
                'seo' => SeoData::make()->title('Đơn hàng của tôi')->noindex(),
                'orders' => $orders,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * The detail is the order page of the sales module, where the owner is authorised.
     */
    public function show(Request $request, string $code): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        /** @var Order $order */
        $order = $customer->orders()->where('code', $code)->firstOrFail();

        return redirect($order->url);
    }
}
