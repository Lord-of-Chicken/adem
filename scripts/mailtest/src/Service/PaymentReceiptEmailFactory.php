<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/** Composes the merchant notification; transport and retries belong to the sender. */
final readonly class PaymentReceiptEmailFactory
{
    public function __construct(
        #[Autowire(param: 'app.contact_email')]
        private string $siteEmail,
        private ?Environment $twig = null,
    ) {
    }

    private function twig(): Environment
    {
        // Outside the container (unit tests, CLI scripts) fall back to a plain loader on templates/.
        return $this->twig ?? new Environment(new FilesystemLoader(\dirname(__DIR__, 2).'/templates'), ['strict_variables' => true]);
    }

    /** @param array<string, mixed> $receipt */
    public function create(Order $order, array $receipt): Email
    {
        $url = $receipt['receipt_url'] ?? null;
        $amount = $receipt['amount_cents'] ?? null;
        if (!StripeReceiptProvider::isReceiptUrl($url) || !is_string($url) || !is_int($amount)
            || $amount !== $order->getTotalCents() || ($receipt['currency'] ?? null) !== 'eur'
            || !is_bool($receipt['livemode'] ?? null) || !is_array($receipt['lines'] ?? null)) {
            throw new \UnexpectedValueException('Cannot compose an incomplete or inconsistent payment receipt.');
        }
        $orderId = $order->getId();
        $date = $order->getPaidAt() ?? $order->getCreatedAt();
        $details = [
            'Commande' => $orderId === null ? 'Non renseignée' : '#'.$orderId,
            'Date du paiement' => $date?->setTimezone(new \DateTimeZone('Europe/Brussels'))->format('d/m/Y H:i:s T') ?? 'Non renseignée',
            'Mode Stripe' => $receipt['livemode'] ? 'Réel' : 'Test',
            'Montant payé' => self::money($amount),
            'Nom du payeur' => self::string($receipt['customer_name'] ?? null),
            'Email du payeur' => self::string($receipt['customer_email'] ?? null),
            'Adresse de facturation' => self::string($receipt['customer_address'] ?? null),
            'Moyen de paiement' => self::string($receipt['payment_method'] ?? null),
            'Session Stripe' => self::string($receipt['session_id'] ?? null),
            'Paiement Stripe' => self::string($receipt['payment_intent_id'] ?? null),
            'Transaction Stripe' => self::string($receipt['charge_id'] ?? null),
        ];
        $text = "Paiement confirmé — Ruelle d’Adem\n\n";
        foreach ($details as $label => $value) {
            $text .= $label.' : '.$value."\n";
        }
        $text .= "\nParticipations payées :\n";
        $htmlLines = [];
        foreach ($receipt['lines'] as $line) {
            if (!is_array($line) || !is_string($line['title'] ?? null) || !is_int($line['quantity'] ?? null)
                || !is_int($line['total_cents'] ?? null)) {
                throw new \UnexpectedValueException('Cannot compose an invalid payment line.');
            }
            $description = $line['title'].' — quantité facturée : '.$line['quantity'];
            if (is_int($line['unit_amount_cents'] ?? null)) {
                $description .= ' — prix unitaire : '.self::money($line['unit_amount_cents']);
            }
            $description .= ' — total : '.self::money($line['total_cents']);
            if (is_string($line['donor_name'] ?? null) && $line['donor_name'] !== '') {
                $description .= ' — nom VIP : '.$line['donor_name'];
            }
            $text .= '- '.$description."\n";
            $htmlLines[] = [
                'title' => $line['title'],
                'quantity' => $line['quantity'],
                'unit' => is_int($line['unit_amount_cents'] ?? null) ? self::money($line['unit_amount_cents']) : null,
                'total' => self::money($line['total_cents']),
                'donor_name' => is_string($line['donor_name'] ?? null) && $line['donor_name'] !== '' ? $line['donor_name'] : null,
            ];
        }
        // A flat-priced tier has one billed Stripe item but may represent several
        // physical flowers. Preserve the original order quantities separately.
        $cartDescriptions = [];
        foreach ($order->getCartData() as $line) {
            if (is_array($line) && is_string($line['tier_id'] ?? null) && is_int($line['quantity'] ?? null)) {
                $description = $line['tier_id'].' — quantité choisie : '.$line['quantity'];
                if (is_string($line['donor_name'] ?? null) && $line['donor_name'] !== '') {
                    $description .= ' — nom VIP : '.$line['donor_name'];
                }
                $cartDescriptions[] = $description;
            }
        }
        if ($cartDescriptions !== []) {
            $text .= "\nDétail de la commande :\n";
            foreach ($cartDescriptions as $description) {
                $text .= '- '.$description."\n";
            }
        }
        $text .= "\nReçu officiel Stripe : ".$url."\n";
        $cartCompact = [];
        foreach ($order->getCartData() as $line) {
            if (is_array($line) && is_string($line['tier_id'] ?? null) && is_int($line['quantity'] ?? null)) {
                $cartCompact[] = $line['tier_id'].' × '.$line['quantity'];
            }
        }
        $html = $this->twig()->render('emails/payment_receipt.html.twig', [
            'livemode' => $receipt['livemode'],
            'amount' => self::money($amount),
            'order_ref' => $orderId === null ? null : '#'.$orderId,
            'paid_at' => $details['Date du paiement'],
            'customer_name' => $details['Nom du payeur'],
            'customer_email' => $details['Email du payeur'],
            'customer_address' => $details['Adresse de facturation'],
            'payment_method' => $details['Moyen de paiement'],
            'lines' => $htmlLines,
            'cart' => $cartCompact,
            'receipt_url' => $url,
            'stripe_refs' => [
                'Session' => $details['Session Stripe'],
                'Paiement' => $details['Paiement Stripe'],
                'Transaction' => $details['Transaction Stripe'],
            ],
        ]);
        $email = (new Email())->from(new Address($this->siteEmail, 'Ruelle d’Adem'))->to($this->siteEmail)
            ->subject(($receipt['livemode'] ? '' : '[TEST] ').'Paiement reçu — commande '.($orderId ?? 'Stripe').' — '.self::money($amount))
            ->text($text)->html($html);
        $payerEmail = $receipt['customer_email'] ?? null;
        if (is_string($payerEmail) && filter_var($payerEmail, FILTER_VALIDATE_EMAIL) !== false
            && !str_contains($payerEmail, "\r") && !str_contains($payerEmail, "\n")) {
            $email->replyTo($payerEmail);
        }
        return $email;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) && $value !== '' ? $value : 'Non renseigné';
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' EUR';
    }
}
