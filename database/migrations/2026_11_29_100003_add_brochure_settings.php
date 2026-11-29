<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/** Adds the brochure to an existing site; a new one gets it from the seeder. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Setting::query()->exists()) {
            return;
        }

        foreach (['outside' => 'Outside', 'inside' => 'Inside'] as $key => $label) {
            Setting::query()->firstOrCreate(['group' => 'company', 'key' => 'brochure_'.$key], [
                'label' => "Brochure — {$label} (PDF)",
                'value' => "/brochure/{$key}.pdf",
                'type' => 'file',
                'description' => 'Shown on About → Company Brochure. Upload a new PDF to replace it.',
                'is_public' => true,
                'sort_order' => 900,
            ]);
        }
    }

    public function down(): void
    {
        Setting::query()->where('group', 'company')->whereIn('key', ['brochure_outside', 'brochure_inside'])->delete();
    }
};
