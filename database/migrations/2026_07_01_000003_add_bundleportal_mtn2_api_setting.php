<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Setting::set('bundleportal_mtn2_api_enabled', '0');
    }

    public function down(): void
    {
        Setting::where('key', 'bundleportal_mtn2_api_enabled')->delete();
    }
};
