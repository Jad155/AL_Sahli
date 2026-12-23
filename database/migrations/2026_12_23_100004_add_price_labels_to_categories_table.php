<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** اسم السعر الأول والثاني لكل فئة رئيسية (التصنيف الفرعي بياخد أسماء أبوه) */
return new class extends Migration
{
    private const LABELS = [
        'human' => ['طبيب', 'عموم'],
        'labs' => ['طبيب', 'عموم'],
        'dental' => ['طبيب', 'طالب'],
        'pharmacists' => ['صيدلي', 'عموم'],
        'braces' => ['صيدلي', 'عموم'],
        'medical_devices' => ['صيدلي', 'عموم'],
    ];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('first_price_label', 50)->nullable()->after('description');
            $table->string('second_price_label', 50)->nullable()->after('first_price_label');
        });

        foreach (self::LABELS as $key => [$first, $second]) {
            DB::table('categories')->where('key', $key)->update(['first_price_label' => $first, 'second_price_label' => $second]);
        }
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn(['first_price_label', 'second_price_label']));
    }
};
