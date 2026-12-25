<?php

declare(strict_types=1);

namespace App\Tests\StripeTestMode;

use App\Entity\Order;
use App\Entity\PaymentReceipt;
use App\Service\StripePaymentService;
use App\Tests\Support\BackendWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\PaymentIntent;

/**
 * Calls the real Stripe API in TEST mode (never live). Run only by
 * .github/workflows/stripe-test-mode.yml with a sk_test_ key:
 *   vendor/bin/phpunit --group stripe-test-mode
 */
#[Group('stripe-test-mode')]
final class StripeTestModeTest extends BackendWebTestCase
{
    private const WEBHOOK_SECRET = 'whsec_audit_fixture';

    protected function setUp(): void
    {
        $key = $_SERVER['STRIPE_SECRET_KEY'] ?? $_ENV['STRIPE_SECRET_KEY'] ?? getenv('STRIPE_SECRET_KEY');
        if (!is_string($key) || !str_starts_with($key, 'sk_test_')) {
            self::fail('STRIPE_SECRET_KEY must be a Stripe TEST key (sk_test_...). Refusing to call Stripe.');
        }
        parent::setUp();
    }

    /** @param array<string, mixed> $object */
    private function deliver(string $eventId, string $type, array $object): void
    {
        $payload = json_encode(['id' => $eventId, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $this->deliverRaw($payload);
    }

    private function deliverRaw(string $payload): void
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, self::WEBHOOK_SECRET);
        $this->client->request('POST', '/stripe/webhook', [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function report(string $line): void
    {
        file_put_contents(dirname(__DIR__, 2).'/var/stripe-test-report.txt', $line."\n", FILE_APPEND);
    }

    public function testCheckoutPaymentIntentAndWebhookAgainstStripeTestApi(): void
    {
        // 1. Real checkout through the site's own controller (cart -> Stripe Checkout).
        $lines = [['line_id' => 'stripe-test', 'tier_id' => 'vip_20', 'quantity' => 2, 'donor_name' => null, 'custom_price_cents' => null]];
        $this->session(['participation_cart_v1' => $lines]);
        $this->client->request('GET', '/fr/checkout');
        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://checkout.stripe.com/', $location);
        $order = $this->em->getRepository(Order::class)->findOneBy([]);
        self::assertNotNull($order);
        $sessionId = (string) $order->getStripeCheckoutSessionId();
        self::assertStringStartsWith('cs_test_', $sessionId);
        $this->report('1. Checkout créé par le site : OK ('.$sessionId.')');
        $this->report('   Lien de paiement test : '.$location);

        // 2. Real retrieval used by the receipt e-mail (line items + products).
        $stripe = static::getContainer()->get(StripePaymentService::class);
        self::assertInstanceOf(StripePaymentService::class, $stripe);
        $session = $stripe->getPaymentReceiptSession($sessionId);
        self::assertSame('open', $session->status);
        self::assertSame(4000, $session->amount_total);
        self::assertSame('eur', $session->currency);
        self::assertSame((string) $order->getId(), $session->metadata['order_id'] ?? null);
        self::assertNotNull($session->line_items);
        self::assertCount(1, $session->line_items->data);
        $this->report('2. Lecture de la session et des lignes (montant 40 €) : OK');

        // 3. Real card payment with Stripe's test card, then the receipt data the site reads.
        $intent = PaymentIntent::create([
            'amount' => 4000, 'currency' => 'eur', 'payment_method' => 'pm_card_visa',
            'payment_method_types' => ['card'], 'confirm' => true,
            'metadata' => ['order_id' => (string) $order->getId(), 'adem_test_mode' => '1'],
        ]);
        self::assertSame('succeeded', $intent->status);
        $charge = $stripe->getPaymentReceiptCharge((string) $intent->id);
        self::assertTrue($charge->paid);
        self::assertIsString($charge->receipt_url);
        $this->report('3. Paiement carte test 4242 + reçu Stripe lisible : OK');

        // 4. Webhook built from the real session, signed like Stripe does.
        /** @var array<string, mixed> $object */
        $object = $session->toArray();
        unset($object['line_items']);
        $object['status'] = 'complete';
        $object['payment_status'] = 'paid';
        $object['payment_intent'] = $intent->id;
        $this->deliver('evt_test_'.bin2hex(random_bytes(6)), 'checkout.session.completed', $object);
        self::assertResponseStatusCodeSame(200);
        $order = $this->reload($order);
        self::assertTrue($order->isPaid());
        self::assertSame($intent->id, $order->getStripePaymentIntentId());
        $receipt = $this->em->getRepository(PaymentReceipt::class)->findOneBy(['order' => $order]);
        self::assertNotNull($receipt);
        $this->report('4. Webhook « paiement terminé » : commande marquée payée, reçu créé : OK');
        $this->report('   E-mail « Paiement reçu » : '.(null !== $receipt->getSentAt() ? 'envoyé (boîte factice)' : 'en attente ('.$receipt->getLastErrorClass().'), normal ici car la session Stripe n\'a pas été payée via la page Stripe'));

        // 5. Clean up: expire the unpaid Stripe session.
        $expired = Session::retrieve($sessionId)->expire();
        self::assertSame('expired', $expired->status);
        $this->report('5. Session de test expirée (nettoyage) : OK');
    }

    /**
     * Full real path: replays the real event of a checkout paid by a person on
     * Stripe's test page (card 4242...). Skipped when no such payment exists.
     */
    public function testReplayOfARealPaidTestCheckout(): void
    {
        $events = Event::all(['type' => 'checkout.session.completed', 'limit' => 20]);
        $event = null;
        foreach ($events->data as $candidate) {
            $obj = $candidate->data->object;
            if ($obj instanceof Session && 'paid' === $obj->payment_status && 'eur' === $obj->currency) {
                $event = $candidate;
                break;
            }
        }
        if (null === $event) {
            $this->report('6. Paiement complet sur la page Stripe : pas encore fait (payer le lien ci-dessus avec 4242 4242 4242 4242, puis relancer)');
            self::markTestSkipped('No paid test checkout yet.');
        }
        $obj = $event->data->object;
        self::assertInstanceOf(Session::class, $obj);
        $order = (new Order())->setStripeCheckoutSessionId((string) $obj->id)->setTotalCents((int) $obj->amount_total)->setCartData([]);
        $this->em->persist($order);
        $this->em->flush();

        $this->deliverRaw(json_encode($event->toArray(), JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(200);
        $order = $this->reload($order);
        self::assertTrue($order->isPaid());
        $receipt = $this->em->getRepository(PaymentReceipt::class)->findOneBy(['order' => $order]);
        self::assertNotNull($receipt);
        self::assertNotNull($receipt->getSentAt(), 'Receipt not sent: '.$receipt->getLastErrorClass());
        $this->report('6. Vrai événement Stripe rejoué ('.$event->id.') : commande payée et e-mail « Paiement reçu » construit : OK');
    }
}
