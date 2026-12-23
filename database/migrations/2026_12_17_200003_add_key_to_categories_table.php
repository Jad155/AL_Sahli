<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مفتاح ثابت للفئات الأساسية (key) حتى تطبيق Flutter ما يعتمد على الاسم العربي أو الرقم:
 * human = بشري، labs = مخابر، dental = أسنان، pharmacists = صيادلة، braces = مشدات، medical_devices = أجهزة طبية.
 * الفئات يلي بتنضاف من التطبيق key تبعها null. المفتاح ما بيتغيّر من الـ API.
 */
return new class extends Migration
{
    private const KEYS = [
        'بشري' => 'human',
        'مخابر' => 'labs',
        'أسنان' => 'dental',
        'صيادلة' => 'pharmacists',
        'مشدات' => 'braces',
        'أجهزة طبية' => 'medical_devices',
    ];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('key', 50)->nullable()->unique()->after('id');
        });

        foreach (self::KEYS as $name => $key) {
            DB::table('categories')->whereNull('parent_id')->whereNull('deleted_at')
                ->where('name', $name)->orderBy('id')->limit(1)->update(['key' => $key]);
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['key']);
            $table->dropColumn('key');
        });
    }
};
