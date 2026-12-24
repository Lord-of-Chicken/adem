<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Chaque clé de traduction doit exister en FR, EN et NL (sinon la page
 * retombe en français sur /en et /nl).
 */
final class TranslationCompletenessTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'nl'];

    /** @return iterable<string, array{string}> */
    public static function domains(): iterable
    {
        yield 'messages' => ['messages'];
        yield 'validators' => ['validators'];
    }

    #[DataProvider('domains')]
    public function testEveryKeyExistsInEveryLocale(string $domain): void
    {
        $keys = [];
        foreach (self::LOCALES as $locale) {
            $file = \dirname(__DIR__, 2).'/translations/'.$domain.'.'.$locale.'.yaml';
            self::assertFileExists($file);
            /** @var array<string, mixed> $data */
            $data = Yaml::parseFile($file) ?? [];
            $keys[$locale] = array_keys($data);
        }

        $all = array_unique(array_merge(...array_values($keys)));
        foreach (self::LOCALES as $locale) {
            self::assertSame([], array_values(array_diff($all, $keys[$locale])), sprintf('Clés absentes de %s.%s.yaml', $domain, $locale));
        }
    }
}
