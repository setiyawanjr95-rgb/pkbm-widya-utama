<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;

/**
 * Tampilan app yang diatur dari panel (Pengaturan Website): nama, logo, warna, kontak.
 * Publik (dipakai sebelum login, dan oleh script build untuk ikon APK/PWA).
 */
class AppConfigController extends Controller
{
    public function __invoke()
    {
        $s = Setting::allValues();

        return response()->json(['data' => [
            'name' => $s['site_name'],
            'short_name' => $s['app_short_name'] ?: $s['site_name'],
            'tagline' => $s['tagline'] ?? '',
            'logo_url' => media_url($s['logo']),
            'primary_color' => $s['app_primary_color'],
            'accent_color' => $s['app_accent_color'],
            'whatsapp_url' => wa_url($s['whatsapp']),
            'phone' => $s['phone'] ?? '',
            'email' => $s['email'] ?? '',
            'address' => $s['address'] ?? '',
            'office_hours' => $s['office_hours'] ?? '',
            'website_url' => route('site.home'),
            'apk_url' => $s['apk_url'] ?? '',
            'webapp_url' => $s['webapp_url'] ?? '',
        ]])->header('Cache-Control', 'public, max-age=300');
    }
}
