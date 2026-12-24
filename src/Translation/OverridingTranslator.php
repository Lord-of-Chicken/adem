<?php

declare(strict_types=1);

namespace App\Translation;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Translation\Formatter\MessageFormatterInterface;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Applies the texts changed from the admin editor on top of the repository
 * translations (domain "messages" only). Everything else goes to the
 * regular translator, so its cache and fallbacks are unchanged.
 */
#[AsDecorator('translator')]
final class OverridingTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface, WarmableInterface
{
    public function __construct(
        #[AutowireDecorated]
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $inner,
        private readonly TranslationOverrideStore $overrides,
        #[Autowire(service: 'translator.formatter')]
        private readonly MessageFormatterInterface $formatter,
    ) {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        if ('' !== $id && 'messages' === ($domain ?? 'messages')) {
            $locale = $locale ?: $this->inner->getLocale();
            if (in_array($locale, TranslationOverrideStore::LOCALES, true)) {
                $text = $this->overrides->overrides($locale)[$id] ?? null;
                if (null !== $text) {
                    if (method_exists($this->inner, 'getGlobalParameters')) {
                        /** @var array<string, mixed> $globals */
                        $globals = $this->inner->getGlobalParameters();
                        $parameters = array_replace($globals, $parameters);
                    }

                    return $this->formatter->format($text, $locale, $parameters);
                }
            }
        }

        return $this->inner->trans($id, $parameters, $domain, $locale);
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return $this->inner->getCatalogue($locale);
    }

    public function getCatalogues(): array
    {
        return $this->inner->getCatalogues();
    }

    public function setLocale(string $locale): void
    {
        $this->inner->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        return $this->inner instanceof WarmableInterface ? $this->inner->warmUp($cacheDir, $buildDir) : [];
    }

    /**
     * Keeps optional methods of the decorated translator reachable (getFallbackLocales, ...).
     *
     * @param array<mixed> $args
     */
    public function __call(string $method, array $args): mixed
    {
        return $this->inner->{$method}(...$args);
    }
}
