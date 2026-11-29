<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AddressRequest;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Support\Provinces;
use App\Support\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Address book. Every lookup goes through the logged-in customer's own addresses,
 * so another customer's id is a 404.
 */
class AddressController extends Controller
{
    public const MAX = 10;

    public function index(Request $request): Response
    {
        return $this->view('account.addresses.index', 'Sổ địa chỉ', [
            'addresses' => $this->customer($request)->addresses()->get(),
            'max' => self::MAX,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->customer($request)->addresses()->count() >= self::MAX) {
            return $this->limitReached();
        }

        return $this->view('account.addresses.form', 'Thêm địa chỉ', [
            'address' => new CustomerAddress(['is_default' => $this->customer($request)->addresses()->doesntExist()]),
            'provinces' => Provinces::groupedOptions(),
        ]);
    }

    public function store(AddressRequest $request): RedirectResponse
    {
        $customer = $this->customer($request);

        if ($customer->addresses()->count() >= self::MAX) {
            return $this->limitReached();
        }

        /** @var CustomerAddress $address */
        $address = $customer->addresses()->create($this->attributes($request) + ['is_default' => false]);

        // The first address is the default whatever the checkbox said.
        if ($request->boolean('is_default') || $customer->addresses()->count() === 1) {
            $address->markAsDefault();
        }

        return redirect()->route('account.addresses')->with('status', 'Đã thêm địa chỉ mới.');
    }

    public function edit(Request $request, int $address): Response
    {
        return $this->view('account.addresses.form', 'Sửa địa chỉ', [
            'address' => $this->find($request, $address),
            'provinces' => Provinces::groupedOptions(),
        ]);
    }

    public function update(AddressRequest $request, int $address): RedirectResponse
    {
        $model = $this->find($request, $address);
        $model->update($this->attributes($request));

        if ($request->boolean('is_default') && ! $model->is_default) {
            $model->markAsDefault();
        }

        return redirect()->route('account.addresses')->with('status', 'Đã cập nhật địa chỉ.');
    }

    public function makeDefault(Request $request, int $address): RedirectResponse
    {
        $this->find($request, $address)->markAsDefault();

        return redirect()->route('account.addresses')->with('status', 'Đã đặt làm địa chỉ mặc định.');
    }

    public function destroy(Request $request, int $address): RedirectResponse
    {
        $model = $this->find($request, $address);
        $wasDefault = $model->is_default;
        $model->delete();

        if ($wasDefault) {
            $this->customer($request)->addresses()->reorder()->orderBy('id')->first()?->markAsDefault();
        }

        return redirect()->route('account.addresses')->with('status', 'Đã xoá địa chỉ.');
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }

    private function find(Request $request, int $id): CustomerAddress
    {
        /** @var CustomerAddress */
        return $this->customer($request)->addresses()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(AddressRequest $request): array
    {
        return $request->safe()->only(['recipient_name', 'phone', 'province_code', 'ward', 'address_line']);
    }

    private function limitReached(): RedirectResponse
    {
        return redirect()->route('account.addresses')->with('error', 'Bạn có thể lưu tối đa '.self::MAX.' địa chỉ. Hãy xoá bớt một địa chỉ cũ trước khi thêm mới.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function view(string $view, string $title, array $data): Response
    {
        return response()
            ->view($view, $data + ['seo' => SeoData::make()->title($title)->noindex()])
            ->header('Cache-Control', 'no-store, private');
    }
}
