<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Who last changed a site setting, and the draft About Davao Oriental text.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Draft text pending PTO approval; the PTO edits it on the Settings page.
     *
     * @return array<string, string>
     */
    private function _aboutDefaults(): array
    {
        return [
            'about_label' => 'About Davao Oriental',
            'about_heading' => "The province where the country's day begins",
            'about_intro' => "Davao Oriental is the Philippines' easternmost province, where the country's first sunrise touches Pusan Point in Caraga. It's the ancestral home of the Mandaya and Kagan peoples, and home to the UNESCO-listed Mount Hamiguitan Range and three of the world's most beautiful bays. Across its 11 municipalities, you'll find quiet beaches, rainforest waterfalls and living indigenous traditions.",
            'about_fact_1_value' => 'Easternmost',
            'about_fact_1_label' => 'Pusan Point, Caraga',
            'about_fact_2_value' => 'UNESCO 2014',
            'about_fact_2_label' => 'Mt. Hamiguitan Range',
            'about_fact_3_value' => '3 bays',
            'about_fact_3_label' => "World's most beautiful",
            'about_fact_4_value' => 'Since 1967',
            'about_fact_4_label' => 'Republic Act 4867',
            'about_link_url' => '',
        ];
    }

    public function up(): void
    {
        Schema::table('tbl_site_settings', function (Blueprint $objTable) {
            $objTable->foreignId('sts_updated_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
        });

        foreach ($this->_aboutDefaults() as $strKey => $strValue) {
            if (! DB::table('tbl_site_settings')->where('sts_key', $strKey)->exists()) {
                DB::table('tbl_site_settings')->insert([
                    'sts_key' => $strKey,
                    'sts_value' => $strValue,
                    'sts_created_at' => now(),
                    'sts_updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('tbl_site_settings')->whereIn('sts_key', array_keys($this->_aboutDefaults()))->delete();

        Schema::table('tbl_site_settings', function (Blueprint $objTable) {
            $objTable->dropConstrainedForeignId('sts_updated_by');
        });
    }
};
