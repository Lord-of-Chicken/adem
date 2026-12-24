<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\MediaItem;
use App\Entity\Order;
use App\Entity\ParticipationTier;
use App\Enum\OrderStatus;
use App\Tests\Support\BackendWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Exercises the EasyAdmin write paths: forms, inline switches, uploads, search and sort. */
final class EasyAdminCrudFlowTest extends BackendWebTestCase
{
    /** Smallest valid PNG (1×1). */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function testInlineSwitchPublishesMediaAndRejectsForeignToken(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $media = $this->media();
        $url = $this->switchUrl('/admin/media-item', 'published', $media->getId());

        $this->toggle($url, false);
        self::assertResponseIsSuccessful();
        self::assertSame('0', $this->client->getResponse()->getContent());
        self::assertFalse($this->reload($media)->isPublished());

        // A token is bound to its own controller and property: it must not work on another switch.
        $member = $this->user('member@example.test');
        $memberUrl = $this->switchUrl('/admin/user', 'newsletter', $member->getId());
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $foreign = $query['csrfToken'] ?? null;
        self::assertIsString($foreign);
        $forged = preg_replace('/csrfToken=[^&]*/', 'csrfToken='.rawurlencode($foreign), $memberUrl);
        self::assertIsString($forged);
        self::assertNotSame($memberUrl, $forged);
        $this->toggle($forged, true);
        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertFalse($this->reload($member)->isNewsletter());
    }

    public function testInlineSwitchChangesOnlyTheNewsletterFlagOfAUser(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $member = $this->user('member@example.test');
        $password = $member->getPassword();

        $this->toggle($this->switchUrl('/admin/user', 'newsletter', $member->getId()), true);

        self::assertResponseIsSuccessful();
        $member = $this->reload($member);
        self::assertTrue($member->isNewsletter());
        self::assertSame($password, $member->getPassword());
        self::assertSame(['ROLE_USER'], $member->getRoles());
    }

    public function testUserFormKeepsOrRehashesPassword(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $member = $this->user('member@example.test');
        $initial = $member->getPassword();

        $this->submitEditForm('/admin/user/'.$member->getId().'/edit', 'User', ['firstName' => 'Renommé']);
        $member = $this->reload($member);
        self::assertSame('Renommé', $member->getFirstName());
        self::assertSame($initial, $member->getPassword());

        $this->submitEditForm('/admin/user/'.$member->getId().'/edit', 'User', [
            'password' => ['first' => 'Nouveau-secret-42', 'second' => 'Nouveau-secret-42'],
        ]);
        $member = $this->reload($member);
        self::assertTrue(self::service(UserPasswordHasherInterface::class)->isPasswordValid($member, 'Nouveau-secret-42'));
    }

    public function testOrderFormSavesStatusAsEnum(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $order = (new Order())->setStripeCheckoutSessionId('cs_test_easyadmin')->setTotalCents(1200)->setCartData([]);
        $this->em->persist($order);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/admin/order/'.$order->getId().'/edit');
        self::assertResponseIsSuccessful();
        $paid = $crawler->filter('select[name="Order[status]"] option')->reduce(
            static fn (Crawler $option): bool => $option->attr('selected') === null && $option->attr('value') !== ''
        );
        self::assertCount(2, $paid);
        $this->submitEditForm('/admin/order/'.$order->getId().'/edit', 'Order', ['status' => (string) $paid->first()->attr('value')]);

        $order = $this->reload($order);
        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(1200, $order->getTotalCents());
    }

    public function testParticipationTierFormSavesPriceAndFlags(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $tier = $this->em->getRepository(ParticipationTier::class)->findOneBy(['active' => true]);
        self::assertNotNull($tier);
        $id = $tier->getId();

        $this->submitEditForm('/admin/participation-tier/'.$id.'/edit', 'ParticipationTier', ['unitPriceEur' => '12.50', 'active' => false]);

        $this->em->clear();
        $tier = $this->em->find(ParticipationTier::class, $id);
        self::assertNotNull($tier);
        self::assertSame('12.50', $tier->getUnitPriceEur());
        self::assertFalse($tier->isActive());
    }

    public function testMediaFormStoresUploadUnderAGeneratedName(): void
    {
        $this->client->loginUser($this->user(admin: true));
        $source = tempnam(sys_get_temp_dir(), 'adem-upload-');
        self::assertIsString($source);
        file_put_contents($source, (string) base64_decode(self::PNG, true));
        $stored = null;

        try {
            $form = $this->form('/admin/media-item/new', 'MediaItem');
            $form->setValues(['MediaItem[title]' => 'Envoi EasyAdmin', 'MediaItem[alt]' => 'Pixel', 'MediaItem[sortOrder]' => '3']);
            $this->client->request('POST', '/admin/media-item/new', $form->getPhpValues(), ['MediaItem' => ['file' => [
                'name' => 'photo.php.png', 'type' => 'image/png', 'tmp_name' => $source, 'error' => \UPLOAD_ERR_OK, 'size' => (int) filesize($source),
            ]]]);
            self::assertResponseRedirects();
            $media = $this->em->getRepository(MediaItem::class)->findOneBy(['title' => 'Envoi EasyAdmin']);
            self::assertNotNull($media);
            $path = (string) $media->getAssetPath();
            // Known before the assertions, so that a failure never leaves the file behind.
            $stored = \dirname(__DIR__, 2).'/public/img/ruelle/'.basename($path);
            self::assertMatchesRegularExpression('#^img/ruelle/[0-9a-f]{32}\.png$#', $path);
            self::assertFileExists($stored);
        } finally {
            foreach ([$source, $stored] as $file) {
                if ($file !== null && is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function testMediaListIsSearchedAndSorted(): void
    {
        $this->client->loginUser($this->user(admin: true));
        foreach (['Zinnia recherche', 'Aster recherche', 'Tulipe'] as $title) {
            $this->media($title);
        }

        self::assertSame(['Aster recherche', 'Zinnia recherche'], $this->titles('/admin/media-item?query=recherche&sort[title]=ASC'));
        self::assertSame(['Zinnia recherche', 'Aster recherche'], $this->titles('/admin/media-item?query=recherche&sort[title]=DESC'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function searches(): iterable
    {
        yield 'user found' => ['/admin/user?query=backend-audit@example.test&sort[email]=ASC', 1];
        yield 'user not found' => ['/admin/user?query=absent@example.test', 0];
        yield 'order found' => ['/admin/order?query=cs_test_search&sort[totalCents]=ASC', 1];
        yield 'order not found' => ['/admin/order?query=cs_test_absent', 0];
        yield 'tier found' => ['/admin/participation-tier?query=begonia_unit&sort[sortOrder]=DESC', 1];
    }

    #[DataProvider('searches')]
    public function testListsReturnOnlyMatchingRows(string $url, int $expected): void
    {
        $this->client->loginUser($this->user(admin: true));
        $this->em->persist((new Order())->setStripeCheckoutSessionId('cs_test_search')->setTotalCents(600)->setCartData([]));
        $this->em->flush();

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount($expected, $crawler->filter('table.datagrid tbody tr[data-id]'));
    }

    /** @return list<string> */
    private function titles(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('table.datagrid tbody tr[data-id] td[data-column="title"]')->each(static fn (Crawler $cell): string => trim($cell->text()));
    }

    private function media(string $title = 'Fixture'): MediaItem
    {
        $media = (new MediaItem())->setTitle($title)->setAssetPath('img/fixture.png')->setSortOrder(0)->setPublished(true);
        $this->em->persist($media);
        $this->em->flush();

        return $media;
    }

    private function switchUrl(string $list, string $field, ?int $id): string
    {
        $crawler = $this->client->request('GET', $list);
        self::assertResponseIsSuccessful();
        $urls = $crawler->filter('input[data-toggle-url]')->each(static fn (Crawler $input): string => (string) $input->attr('data-toggle-url'));
        foreach ($urls as $url) {
            if (str_contains($url, $list.'/'.$id.'/edit') && str_contains($url, 'fieldName='.$field)) {
                return $url;
            }
        }
        self::fail(sprintf('No "%s" switch for entity %d in %s.', $field, (int) $id, $list));
    }

    private function toggle(string $url, bool $value): void
    {
        $this->client->request('PATCH', $url.'&newValue='.($value ? 'true' : 'false'), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    private function form(string $url, string $name): Form
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[name="'.$name.'"]')->form();
    }

    /** @param array<string, mixed> $values */
    private function submitEditForm(string $url, string $name, array $values): void
    {
        $data = $this->form($url, $name)->getPhpValues();
        $fields = $data[$name] ?? null;
        self::assertIsArray($fields);
        foreach ($values as $field => $value) {
            if ($value === false) {
                unset($fields[$field]);
            } else {
                $fields[$field] = $value;
            }
        }
        $data[$name] = $fields;
        $this->client->request('POST', $url, $data);
        self::assertResponseRedirects();
    }
}
