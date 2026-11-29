<?php

namespace App\Filament\Support;

use App\Providers\Filament\AdminPanelProvider;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff avatar drawn locally as an inline SVG with the initials (the default
 * provider sends every staff name to ui-avatars.com).
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $words = preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record))) ?: [];
        $initials = mb_strtoupper(implode('', array_map(
            static fn (string $word): string => mb_substr(preg_replace('/^[^\p{L}\p{N}]+/u', '', $word) ?? '', 0, 1),
            // First and last word: "Nguyễn Văn An" → "NA".
            array_values(array_unique([reset($words) ?: '', end($words) ?: ''])),
        )), 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="'.AdminPanelProvider::BRAND_COLOR.'"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#fff" font-family="Inter,Arial,sans-serif" font-size="26" font-weight="600">'
            .htmlspecialchars($initials !== '' ? $initials : '?', ENT_QUOTES | ENT_XML1, 'UTF-8')
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
