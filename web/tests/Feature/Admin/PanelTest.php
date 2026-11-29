<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Brands\Pages\ManageBrands;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_tmp(): void
    {
        $this->actingAsAdmin();
        \App\Models\Brand::factory()->count(2)->create();
        Livewire::test(ManageBrands::class)->assertOk();
        $this->get('/backend/brands')->assertOk();
    }
}
