<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            // Storefront brand colour (hex). Existing stores keep the SabiCart green.
            $t->string('storefront_color', 7)->default('#0f5a43')->after('whatsapp_number');
            // Full store location address collected during onboarding.
            $t->text('address')->nullable()->after('storefront_color');
            // Business / identity verification (Korapay KYB for CAC businesses,
            // KYC for individuals). Raw BVNs are never stored — only a masked
            // reference and Korapay's verification outcome.
            $t->string('business_type', 20)->nullable()->after('address');
            $t->string('business_name')->nullable()->after('business_type');
            $t->string('business_registration_number', 40)->nullable()->after('business_name');
            $t->string('verification_type', 10)->nullable()->after('business_registration_number');
            $t->string('verification_status', 20)->default('unverified')->after('verification_type');
            $t->string('verification_reference', 120)->nullable()->after('verification_status');
            $t->text('verification_message')->nullable()->after('verification_reference');
            $t->timestamp('verification_checked_at')->nullable()->after('verification_message');
            $t->string('verification_name')->nullable()->after('verification_checked_at');
            $t->string('verification_id_masked', 40)->nullable()->after('verification_name');
            // New admin-onboarded stores must finish store setup before using
            // the dashboard. Existing stores default to 0 so they keep access.
            $t->boolean('onboarding_required')->default(false)->after('verification_id_masked');
            $t->timestamp('onboarded_at')->nullable()->after('onboarding_required');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn([
                'storefront_color', 'address', 'business_type', 'business_name',
                'business_registration_number', 'verification_type', 'verification_status',
                'verification_reference', 'verification_message', 'verification_checked_at',
                'verification_name', 'verification_id_masked', 'onboarding_required', 'onboarded_at',
            ]);
        });
    }
};
