<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use App\Translation\TranslationOverrideStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class TranslationOverrideStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/adem-overrides-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/base', 0777, true);
        file_put_contents($this->dir.'/base/messages.fr.yaml', <<<'YAML'
            # Accueil
            home.title: "Titre"
            home.block: |-
              Ligne un.

              Ligne deux.
            home.after: "Après"

            # Pied
            footer.text: "Pied"

            YAML);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/{base,over}/*', GLOB_BRACE) ?: [] as $file) {
            unlink($file);
        }
        foreach (['base', 'over', ''] as $sub) {
            if (is_dir($this->dir.'/'.$sub)) {
                rmdir($this->dir.'/'.$sub);
            }
        }
    }

    private function store(): TranslationOverrideStore
    {
        return new TranslationOverrideStore($this->dir.'/base', $this->dir.'/over');
    }

    public function testOnlyChangedKeysAreStoredAndRepositoryFileIsUntouched(): void
    {
        $before = (string) file_get_contents($this->dir.'/base/messages.fr.yaml');
        $texts = $this->store()->base('fr');
        $texts['home.title'] = 'Nouveau titre';
        $texts['home.new'] = 'Ajout';

        self::assertSame(2, $this->store()->saveFromEditor('fr', $texts));
        self::assertSame(['home.new' => 'Ajout', 'home.title' => 'Nouveau titre'], Yaml::parseFile($this->dir.'/over/messages.fr.yaml'));
        self::assertSame($before, file_get_contents($this->dir.'/base/messages.fr.yaml'));
        self::assertSame('Nouveau titre', $this->store()->overrides('fr')['home.title']);
    }

    public function testEditorContentKeepsCommentsAndReplacesBlockValues(): void
    {
        $texts = $this->store()->base('fr');
        $texts['home.block'] = "Autre un.\n\nAutre deux.";
        $this->store()->saveFromEditor('fr', $texts);

        $content = $this->store()->editorContent('fr');
        self::assertStringContainsString('# Accueil', $content);
        self::assertStringContainsString('# Pied', $content);
        self::assertStringNotContainsString('Ligne deux', $content);
        $parsed = Yaml::parse($content);
        self::assertIsArray($parsed);
        self::assertSame("Autre un.\n\nAutre deux.", $parsed['home.block']);
        self::assertSame('Après', $parsed['home.after']);
        self::assertSame('Pied', $parsed['footer.text']);
    }

    public function testSavingTheOriginalTextsOrResettingRemovesTheOverrides(): void
    {
        $texts = $this->store()->base('fr');
        $texts['footer.text'] = 'Autre';
        $this->store()->saveFromEditor('fr', $texts);
        self::assertFileExists($this->dir.'/over/messages.fr.yaml');

        $this->store()->reset('fr');
        self::assertFileDoesNotExist($this->dir.'/over/messages.fr.yaml');
        self::assertSame([], $this->store()->overrides('fr'));
        self::assertSame(file_get_contents($this->dir.'/base/messages.fr.yaml'), $this->store()->editorContent('fr'));
    }

    public function testUnknownLocaleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store()->overrides('../etc');
    }
}
