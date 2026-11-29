<?php

namespace App\Services\Seo;

use App\Support\Seo\Schema;
use App\Support\Settings;

/**
 * Body of /robots.txt.
 *
 * While setting `seo.index_site` is off (staging, previews) every robot is
 * shut out. Otherwise all public content is open and the private areas are
 * closed; the AI crawlers are named explicitly with the very same rules to say
 * they are welcome (same policy as the live toshiko.vn). Parameter traps such
 * as `?sort=` or filters are handled by `noindex` on the page, not here:
 * a robots block would stop crawlers from ever seeing that `noindex`.
 */
class RobotsTxt
{
    /**
     * Paths closed to every robot.
     *
     * @var list<string>
     */
    public const DISALLOWED = [
        '/backend/', '/livewire/', '/gio-hang', '/thanh-toan', '/don-hang', '/tra-cuu-don-hang', '/tai-khoan',
        '/payment/', '/webhooks/', '/search', '/so-sanh', '/feed/', '/api/',
    ];

    /**
     * Crawlers of search and AI products that are named explicitly.
     *
     * @var array<string, list<string>>
     */
    public const AI_CRAWLERS = [
        'OpenAI (ChatGPT): huấn luyện, tìm kiếm, mở trang khi người dùng hỏi' => ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User'],
        'Google Gemini' => ['Google-Extended'],
        'Anthropic (Claude)' => ['ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'anthropic-ai'],
        'Perplexity' => ['PerplexityBot', 'Perplexity-User'],
        'Apple (Siri, Apple Intelligence)' => ['Applebot', 'Applebot-Extended'],
        'Meta AI' => ['meta-externalagent', 'meta-webindexer', 'meta-externalfetcher'],
        'Amazon (Alexa, Rufus)' => ['Amazonbot', 'Amzn-SearchBot', 'Amzn-User'],
        'Mistral (Le Chat)' => ['MistralAI-Training', 'MistralAI-Index', 'MistralAI-User'],
        'DuckDuckGo, You.com, Cohere, Allen Institute for AI' => ['DuckAssistBot', 'YouBot', 'cohere-ai', 'AI2Bot'],
        'Common Crawl: nguồn dữ liệu huấn luyện của nhiều mô hình AI' => ['CCBot'],
    ];

    public function render(): string
    {
        if (! Settings::bool('seo.index_site', true)) {
            return "# Trang này đang tắt lập chỉ mục.\nUser-agent: *\nDisallow: /\n";
        }

        $rules = array_map(static fn (string $path): string => 'Disallow: '.$path, self::DISALLOWED);
        $rules[] = 'Allow: /img/';

        $lines = [
            '# Mọi bot, gồm công cụ tìm kiếm và bot AI, được đọc toàn bộ nội dung công khai.',
            '# Chỉ chặn trang quản trị, giỏ hàng, thanh toán, tài khoản, API và feed.',
            '# Trang lọc và sắp xếp được xử lý bằng thẻ noindex trong trang, không chặn ở đây.',
            '',
            'User-agent: *',
            ...$rules,
            '',
            '# Bot AI nêu tên để thể hiện rõ là được phép. Quy tắc giống hệt nhóm trên.',
        ];

        foreach (self::AI_CRAWLERS as $comment => $agents) {
            $lines[] = '# '.$comment;

            foreach ($agents as $agent) {
                $lines[] = 'User-agent: '.$agent;
            }
        }

        array_push($lines, ...$rules);
        array_push($lines, '', 'Sitemap: '.Schema::url('/sitemap.xml'));

        return implode("\n", $lines)."\n";
    }
}
