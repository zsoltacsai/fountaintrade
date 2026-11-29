<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n;

use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\TranslationCatalog;
use FountainTrade\Core\I18n\FileTranslationCatalog;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

final class CheckTranslationsCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ft-i18n-test-'.uniqid();
        (new Filesystem)->makeDirectory($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    public function test_command_succeeds_for_application_translations(): void
    {
        $command = $this->artisan('ft:i18n:check');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertExitCode(0);
    }

    public function test_audit_succeeds_when_all_keys_match_across_locales(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save'],
            huJson: ['common.save' => 'Mentés'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template><button>{{ t("common.save") }}</button></template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $catalog = $this->makeCatalog();
        $result = $catalog->audit(['en', 'hu']);

        $this->assertTrue($result->isValid());
        $this->assertSame(['en' => [], 'hu' => []], $result->missingByLocale);
        $this->assertSame([], $result->untranslatedReferences);
    }

    public function test_audit_and_command_fail_when_key_is_missing_in_one_locale(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save', 'common.only_en' => 'Only EN'],
            huJson: ['common.save' => 'Mentés'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia', 'only_hu' => 'Csak HU'],
        );

        $catalog = $this->makeCatalog();
        $result = $catalog->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['demo::messages.only_hu'], $result->missingByLocale['en']);
        $this->assertSame(['common.only_en'], $result->missingByLocale['hu']);

        $this->app->instance(TranslationCatalog::class, $catalog);

        $command = $this->artisan('ft:i18n:check');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command
            ->expectsOutputToContain('common.only_en')
            ->expectsOutputToContain('demo::messages.only_hu')
            ->assertExitCode(1);
    }

    public function test_audit_fails_when_source_references_an_undefined_key(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save'],
            huJson: ['common.save' => 'Mentés'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template><span>{{ t("common.missing_in_both") }}</span></template>',
            phpSource: '<?php echo __("demo::messages.missing_php");',
        );

        $catalog = $this->makeCatalog();
        $result = $catalog->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['common.missing_in_both', 'demo::messages.missing_php'], $result->untranslatedReferences);
    }

    public function test_empty_translation_is_reported(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save'],
            huJson: ['common.save' => '  '],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template>{{ t("common.save") }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['en' => [], 'hu' => []], $result->missingByLocale);
        $this->assertSame(['en' => [], 'hu' => ['common.save']], $result->emptyByLocale);
    }

    public function test_placeholder_mismatch_between_locales_is_reported(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save :name for {count}'],
            huJson: ['common.save' => ':title mentése'],
            enModulePhp: ['greet' => 'Hello :name'],
            huModulePhp: ['greet' => 'Szia :name'],
            vueSource: '<template>{{ t("common.save") }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(
            ['common.save' => ['en' => ['count', 'name'], 'hu' => ['title']]],
            $result->placeholderMismatches,
        );
    }

    public function test_unused_key_is_reported_but_indirect_literals_and_sentence_keys_are_not(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save', 'nav.home' => 'Home', 'common.stale' => 'Stale', 'Hello!' => 'Hello!'],
            huJson: ['common.save' => 'Mentés', 'nav.home' => 'Kezdőlap', 'common.stale' => 'Elavult', 'Hello!' => 'Szia!'],
            enModulePhp: ['greet' => 'Hello', 'switch_to' => 'Switch to :language'],
            huModulePhp: ['greet' => 'Szia', 'switch_to' => 'Váltás erre: :language'],
            vueSource: "<script setup>const items = [{ title: 'nav.home' }];</script><template>{{ t('common.save') }}</template>",
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['common.stale', 'demo::messages.switch_to'], $result->unusedKeys);

        $this->app->instance(TranslationCatalog::class, $this->makeCatalog());

        $command = $this->artisan('ft:i18n:check');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('demo::messages.switch_to')->assertExitCode(1);
    }

    public function test_framework_group_files_are_not_reported_as_unused_but_still_need_parity(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save'],
            huJson: ['common.save' => 'Mentés'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template>{{ t("common.save") }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $fs = new Filesystem;
        $fs->makeDirectory($this->tempDir.'/lang/en', 0755, true);
        $fs->makeDirectory($this->tempDir.'/lang/hu', 0755, true);
        $fs->put($this->tempDir.'/lang/en/validation.php', "<?php\nreturn ['required' => 'The :attribute field is required.', 'min' => ['string' => 'At least :min characters.']];\n");
        $fs->put($this->tempDir.'/lang/hu/validation.php', "<?php\nreturn ['required' => 'A(z) :attribute mező kötelező.'];\n");

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertSame([], $result->unusedKeys);
        $this->assertSame(['en' => [], 'hu' => ['validation.min.string']], $result->missingByLocale);
    }

    public function test_formal_address_in_hungarian_is_reported(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save', 'auth.hint' => 'Enter your password.', 'auth.note' => 'The app provides the code.', 'auth.alone' => 'Standalone'],
            huJson: ['common.save' => 'Mentés', 'auth.hint' => 'Kérjük, adja meg a jelszavát.', 'auth.note' => 'A kódot az alkalmazás adja.', 'auth.alone' => 'Önálló'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Ön már tag.'],
            vueSource: '<template>{{ t("common.save") }} {{ t("auth.hint") }} {{ t("auth.note") }} {{ t("auth.alone") }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['hu' => ['auth.hint', 'demo::messages.greet']], $result->formalAddressByLocale);

        $this->app->instance(TranslationCatalog::class, $this->makeCatalog());

        $command = $this->artisan('ft:i18n:check');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('Formal address in 2 translation(s) in [hu]')->assertExitCode(1);
    }

    public function test_every_supported_locale_needs_a_locale_name_key(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save', 'locale.en' => 'English'],
            huJson: ['common.save' => 'Mentés', 'locale.en' => 'English'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template>{{ t("common.save") }} {{ t(`locale.${code}`) }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
            withLocaleNames: false,
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertFalse($result->isValid());
        $this->assertSame(['en' => ['locale.hu'], 'hu' => ['locale.hu']], $result->missingByLocale);
        $this->assertSame([], $result->unusedKeys);
    }

    public function test_dynamic_template_key_marks_matching_keys_as_used(): void
    {
        $this->seedFixtureTree(
            enJson: ['common.save' => 'Save', 'status.active' => 'Active', 'status.closed' => 'Closed'],
            huJson: ['common.save' => 'Mentés', 'status.active' => 'Aktív', 'status.closed' => 'Lezárt'],
            enModulePhp: ['greet' => 'Hello'],
            huModulePhp: ['greet' => 'Szia'],
            vueSource: '<template>{{ t("common.save") }} {{ t(`status.${state}`) }}</template>',
            phpSource: '<?php echo __("demo::messages.greet");',
        );

        $result = $this->makeCatalog()->audit(['en', 'hu']);

        $this->assertTrue($result->isValid());
        $this->assertSame([], $result->unusedKeys);
    }

    private function makeCatalog(): FileTranslationCatalog
    {
        return new FileTranslationCatalog(
            locales: $this->app->make(LocaleRegistry::class),
            rootLangPath: $this->tempDir.DIRECTORY_SEPARATOR.'lang',
            modulesPath: $this->tempDir.DIRECTORY_SEPARATOR.'modules',
            scanPaths: [$this->tempDir.DIRECTORY_SEPARATOR.'src'],
        );
    }

    /**
     * @param  array<string, string>  $enJson
     * @param  array<string, string>  $huJson
     * @param  array<string, string>  $enModulePhp
     * @param  array<string, string>  $huModulePhp
     */
    private function seedFixtureTree(
        array $enJson,
        array $huJson,
        array $enModulePhp,
        array $huModulePhp,
        string $vueSource = '',
        string $phpSource = '',
        bool $withLocaleNames = true,
    ): void {
        if ($withLocaleNames) {
            $enJson += ['locale.en' => 'English', 'locale.hu' => 'Magyar'];
            $huJson += ['locale.en' => 'English', 'locale.hu' => 'Magyar'];
        }

        $fs = new Filesystem;
        $fs->makeDirectory($this->tempDir.'/lang', 0755, true);
        $fs->makeDirectory($this->tempDir.'/modules/Demo/lang/en', 0755, true);
        $fs->makeDirectory($this->tempDir.'/modules/Demo/lang/hu', 0755, true);
        $fs->makeDirectory($this->tempDir.'/src', 0755, true);

        $fs->put($this->tempDir.'/lang/en.json', json_encode($enJson, JSON_THROW_ON_ERROR));
        $fs->put($this->tempDir.'/lang/hu.json', json_encode($huJson, JSON_THROW_ON_ERROR));
        $fs->put($this->tempDir.'/modules/Demo/module.json', json_encode(['name' => 'demo', 'version' => '2.0.0'], JSON_THROW_ON_ERROR));
        $fs->put($this->tempDir.'/modules/Demo/lang/en/messages.php', "<?php\nreturn ".var_export($enModulePhp, true).";\n");
        $fs->put($this->tempDir.'/modules/Demo/lang/hu/messages.php', "<?php\nreturn ".var_export($huModulePhp, true).";\n");

        if ($vueSource !== '') {
            $fs->put($this->tempDir.'/src/App.vue', $vueSource);
        }

        if ($phpSource !== '') {
            $fs->put($this->tempDir.'/src/Sample.php', $phpSource);
        }
    }
}
