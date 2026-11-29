<?php

namespace App\Filament\Resources\Content\Posts\Pages;

use App\Filament\Resources\Content\Posts\PostResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePost extends CreateRecord
{
    protected static string $resource = PostResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return PostResource::normalize($data);
    }
}
