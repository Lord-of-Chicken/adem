<?php

declare(strict_types=1);

namespace App\Translation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Stores the texts changed from the admin translation editor.
 *
 * The files live in var/ (never overwritten by a deployment) and only hold
 * the keys that differ from translations/messages.<locale>.yaml, so later
 * changes made in the repository still show up for every other key.
 */
final class TranslationOverrideStore
{
    public const LOCALES = ['fr', 'en', 'nl'];

    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/translations')]
        private readonly string $baseDir,
        #[Autowire('%app.translation_overrides_dir%')]
        private readonly string $overrideDir,
    ) {
    }

    /**
     * @return array<string, string> Texts of the repository file, flattened (dot keys)
     */
    public function base(string $locale): array
    {
        $this->assertLocale($locale);

        return self::flatten(Yaml::parseFile($this->baseFile($locale)));
    }

    public function baseContent(string $locale): string
    {
        $this->assertLocale($locale);

        return (string) file_get_contents($this->baseFile($locale));
    }

    /**
     * @return array<string, string> Texts changed from the admin, by key
     */
    public function overrides(string $locale): array
    {
        $this->assertLocale($locale);

        if (!isset($this->loaded[$locale])) {
            $file = $this->overrideFile($locale);
            $this->loaded[$locale] = is_file($file) ? self::flatten(Yaml::parseFile($file)) : [];
        }

        return $this->loaded[$locale];
    }

    /**
     * Keeps only the keys whose text differs from the repository file.
     *
     * @param array<string, string> $texts Full set of texts submitted by the editor
     *
     * @return int Number of texts that now differ from the repository file
     */
    public function saveFromEditor(string $locale, array $texts): int
    {
        $base = $this->base($locale);
        $overrides = [];
        foreach ($texts as $key => $value) {
            if (!array_key_exists($key, $base) || $base[$key] !== $value) {
                $overrides[$key] = $value;
            }
        }

        $file = $this->overrideFile($locale);
        if ([] === $overrides) {
            if (is_file($file)) {
                unlink($file);
            }
        } else {
            if (!is_dir($this->overrideDir) && !mkdir($this->overrideDir, 0775, true) && !is_dir($this->overrideDir)) {
                throw new \RuntimeException('Cannot create the translation overrides directory.');
            }
            ksort($overrides);
            $tmp = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
            file_put_contents($tmp, Yaml::dump($overrides, 1, 4, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
            rename($tmp, $file);
        }

        $this->loaded[$locale] = $overrides;

        return \count($overrides);
    }

    public function reset(string $locale): void
    {
        $this->saveFromEditor($locale, []);
    }

    /**
     * Repository file as text, with the admin changes written in place so the
     * editor keeps the comments and sections of the original file.
     */
    public function editorContent(string $locale): string
    {
        $overrides = $this->overrides($locale);
        if ([] === $overrides) {
            return $this->baseContent($locale);
        }

        $lines = preg_split('/\R/', rtrim($this->baseContent($locale))) ?: [];
        $out = [];
        $skipBlock = false;
        $pendingBlank = 0;
        $seen = [];
        foreach ($lines as $line) {
            if ($skipBlock) {
                if ('' === trim($line)) {
                    ++$pendingBlank;
                    continue;
                }
                if (' ' === $line[0] || "\t" === $line[0]) {
                    $pendingBlank = 0;
                    continue;
                }
                $skipBlock = false;
                for (; $pendingBlank > 0; --$pendingBlank) {
                    $out[] = '';
                }
            }
            if (preg_match('/^([^\s#][^:]*):(\s|$)/', $line, $m) === 1) {
                $key = trim($m[1], " \"'");
                if (array_key_exists($key, $overrides)) {
                    $out[] = rtrim(Yaml::dump([$key => $overrides[$key]], 1, 4, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
                    $seen[$key] = true;
                    $skipBlock = true;
                    continue;
                }
            }
            $out[] = $line;
        }

        $extra = array_diff_key($overrides, $seen);
        if ([] !== $extra) {
            $out[] = '';
            $out[] = '# Ajouts';
            $out[] = rtrim(Yaml::dump($extra, 1, 4, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
        }

        return implode("\n", array_map('rtrim', $out))."\n";
    }

    /**
     * @return array<string, string>
     */
    public static function flatten(mixed $data, string $prefix = ''): array
    {
        if (!is_array($data)) {
            return [];
        }
        $flat = [];
        foreach ($data as $key => $value) {
            $fullKey = '' === $prefix ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $flat += self::flatten($value, $fullKey);
            } elseif (is_scalar($value) || null === $value) {
                $flat[$fullKey] = (string) $value;
            }
        }

        return $flat;
    }

    private function baseFile(string $locale): string
    {
        return $this->baseDir.'/messages.'.$locale.'.yaml';
    }

    private function overrideFile(string $locale): string
    {
        return $this->overrideDir.'/messages.'.$locale.'.yaml';
    }

    private function assertLocale(string $locale): void
    {
        if (!in_array($locale, self::LOCALES, true)) {
            throw new \InvalidArgumentException('Unsupported locale.');
        }
    }
}
