<?php

namespace App\Http\Controllers\Content;

use App\Enums\LeadType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\ContactRequest;
use App\Services\Content\LeadService;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /lien-he: company information and a contact form that creates a Lead of type contact.
 * The thank-you state is a plain query string (`?sent=1`), not a session flash, so the page stays cacheable.
 */
class ContactController extends Controller
{
    public function show(Request $request): View
    {
        $sent = $request->query('sent') === '1';
        $site = fn (string $key) => Settings::get('site.'.$key);

        $seo = SeoData::make()
            ->title('Liên hệ Toshiko – hotline, địa chỉ, giờ làm việc')
            ->description('Liên hệ Toshiko: hotline tư vấn '.$site('hotline_sales').', bảo hành '.$site('hotline_warranty').', địa chỉ trụ sở và giờ làm việc. Gửi yêu cầu để được tư vấn miễn phí.')
            ->canonical('/lien-he')
            ->schema(Schema::breadcrumb([['Trang chủ', '/'], ['Liên hệ', '/lien-he']]), $this->contactPage());

        if ($sent) {
            $seo->noindex();
        }

        return view('content.contact.show', [
            'seo' => $seo,
            'sent' => $sent,
            'company' => [
                'name' => $site('legal_name'),
                'address' => $site('address'),
                'tax_code' => $site('tax_code'),
                'email' => $site('email'),
                'hours' => $site('opening_hours'),
                'hotline_sales' => $site('hotline_sales'),
                'hotline_warranty' => $site('hotline_warranty'),
                'zalo_url' => $site('zalo_url'),
                'facebook_url' => $site('facebook_url'),
                'messenger_url' => $site('messenger_url'),
            ],
        ]);
    }

    public function store(ContactRequest $request, LeadService $leads): RedirectResponse
    {
        if (! $request->isSpam()) {
            $leads->create(LeadType::Contact, [
                ...$request->safe()->only(['name', 'phone', 'email', 'message']),
                'source' => 'contact-page',
                'page_url' => url('/lien-he'),
            ]);
        }

        return redirect('/lien-he?sent=1');
    }

    /**
     * @return array<string, mixed>
     */
    private function contactPage(): array
    {
        return [
            '@type' => 'ContactPage',
            '@id' => Schema::url('/lien-he').'#contact',
            'url' => Schema::url('/lien-he'),
            'name' => 'Liên hệ Toshiko',
            'inLanguage' => 'vi-VN',
        ];
    }
}
