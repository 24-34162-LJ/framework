<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/LanguageTest.php
 * Feature: Testing - Language
 * Purpose: Tests the language picker: the choice is saved on the user, the page then uses it,
 *          unknown languages are refused, and every translation file has the same keys and placeholders.
 */

namespace Tests\Feature;

use App\Models\User;
use App\Support\JsTranslations;
use App\Support\Language;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use CreatesNotificationTables;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        if (! Schema::hasColumn('users', 'locale')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('locale', 5)->default('en'));
        }
        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId([
            'full_name' => 'Staff', 'email' => 'staff@example.com', 'role' => 'staff', 'status' => 'active',
        ]));
        Route::middleware('web')->get('/_test/locale', fn () => app()->getLocale().'|'.__('Logout'));
    }

    public function test_user_can_switch_language_and_pages_follow_it(): void
    {
        $this->actingAs($this->user)->from('/dashboard')
            ->post(route('preferences.language'), ['locale' => 'ja'])
            ->assertRedirect('/dashboard');
        $this->assertSame('ja', $this->user->fresh()->locale);

        $this->actingAs($this->user->fresh())->get('/_test/locale')->assertSeeText('ja|ログアウト');

        $this->actingAs($this->user)->post(route('preferences.language'), ['locale' => 'tl']);
        $this->actingAs($this->user->fresh())->get('/_test/locale')->assertSeeText('tl|Mag-logout');

        foreach (['zh_CN' => '退出登录', 'ko' => '로그아웃'] as $code => $logout) {
            $this->actingAs($this->user)->post(route('preferences.language'), ['locale' => $code]);
            $this->actingAs($this->user->fresh())->get('/_test/locale')->assertSeeText($code.'|'.$logout);
        }
    }

    public function test_unknown_language_is_refused_and_english_is_the_default(): void
    {
        $this->actingAs($this->user)->post(route('preferences.language'), ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertSame('en', $this->user->fresh()->locale);
        $this->actingAs($this->user->fresh())->get('/_test/locale')->assertSeeText('en|Logout');
    }

    public function test_every_script_text_has_a_translation_and_reaches_the_page(): void
    {
        $keys = json_decode(file_get_contents(resource_path('i18n/js-keys.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (array_keys(Language::LANGUAGES) as $code) {
            if ($code !== 'en') {
                $missing = array_diff($keys, array_keys(JsTranslations::forLocale($code)));
                $this->assertSame([], array_values($missing), "$code.json is missing script texts");
            }
        }
        $this->assertSame([], JsTranslations::forLocale('en'));
        $this->assertSame('アップロードに失敗しました。', JsTranslations::forLocale('ja')['Upload failed.']);
    }

    public function test_validation_and_flash_messages_follow_the_language(): void
    {
        app()->setLocale('ja');
        $this->assertSame('メールアドレスは必須です。', validator([], ['email' => 'required'])->errors()->first('email'));
        $this->assertSame('アカウントを作成しました。', __('Account created.'));
        app()->setLocale('ko');
        $this->assertSame('청구서 B-1을(를) 만들었습니다.', __('Bill :billing_no was created.', ['billing_no' => 'B-1']));
    }

    public function test_translation_files_have_the_same_keys_and_placeholders(): void
    {
        $files = [];
        foreach (array_keys(Language::LANGUAGES) as $code) {
            if ($code !== 'en') {
                $files[$code] = json_decode(file_get_contents(lang_path($code.'.json')), true, flags: JSON_THROW_ON_ERROR);
            }
        }
        $keys = array_keys(reset($files));
        foreach ($files as $code => $lines) {
            $this->assertSame($keys, array_keys($lines), "$code.json has different keys");
            foreach ($lines as $english => $translated) {
                preg_match_all('/:[A-Za-z_]+/', $english, $want);
                preg_match_all('/:[A-Za-z_]+/', $translated, $got);
                $this->assertEqualsCanonicalizing(array_unique($want[0]), array_unique($got[0]), "$code: placeholders of \"$english\"");
                $this->assertSame(substr_count($english, '|'), substr_count($translated, '|'), "$code: plural forms of \"$english\"");
            }
        }
    }
}
