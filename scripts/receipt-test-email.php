<?php
// Envoie (ou affiche avec --preview) un e-mail « Paiement reçu » FICTIF, marqué [TEST].
// Aucune écriture en base, aucun appel Stripe.
declare(strict_types=1);

use App\Entity\Order;
use App\Service\PaymentReceiptEmailFactory;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

$root = $argv[1] ?? getcwd();
require $root.'/vendor/autoload.php';
$preview = in_array('--preview', $argv, true);

$order = new Order();
$order->setTotalCents(4500);
$order->setCartData([
    ['tier_id' => 'fleur', 'quantity' => 3, 'donor_name' => ''],
    ['tier_id' => 'vip', 'quantity' => 1, 'donor_name' => 'Famille Exemple'],
]);
$order->setCreatedAt(new DateTimeImmutable('now'));
$order->setPaidAt(new DateTimeImmutable('now'));
$receipt = [
    'receipt_url' => 'https://pay.stripe.com/receipts/payment/EXEMPLE-TEST',
    'amount_cents' => 4500,
    'currency' => 'eur',
    'livemode' => false,
    'customer_name' => 'Client Exemple (TEST)',
    'customer_email' => 'client.exemple@example.com',
    'customer_address' => 'Rue Exemple 1, 1000 Bruxelles, BE',
    'payment_method' => 'Carte Visa •••• 4242',
    'session_id' => 'cs_test_EXEMPLE',
    'payment_intent_id' => 'pi_test_EXEMPLE',
    'charge_id' => 'ch_test_EXEMPLE',
    'lines' => [
        ['title' => 'Une fleur pour la ruelle', 'quantity' => 1, 'unit_amount_cents' => 1500, 'total_cents' => 1500],
        ['title' => 'Participation VIP', 'quantity' => 1, 'unit_amount_cents' => 3000, 'total_cents' => 3000, 'donor_name' => 'Famille Exemple'],
    ],
];
$email = (new PaymentReceiptEmailFactory('info@ruelledadem.com'))->create($order, $receipt);
$email->subject('[TEST APERÇU] '.$email->getSubject());

if ($preview) {
    echo "SUBJECT: ".$email->getSubject()."\n".$email->getHtmlBody();
    exit(0);
}
(new Dotenv())->bootEnv($root.'/.env');
$dsn = $_SERVER['MAILER_DSN'] ?? $_ENV['MAILER_DSN'] ?? '';
if ($dsn === '' || str_starts_with($dsn, 'null://')) { fwrite(STDERR, "MAILER_DSN non configuré (null) : aucun envoi possible.\n"); exit(2); }
(new Mailer(Transport::fromDsn($dsn)))->send($email);
echo "Envoyé à ".$email->getTo()[0]->getAddress()." : ".$email->getSubject()."\n";
