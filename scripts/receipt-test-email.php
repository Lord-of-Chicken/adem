<?php
// Envoie les 4 e-mails du site (nouveau modèle) avec des données FICTIVES vers info@ruelledadem.com. Aucune écriture en base.
declare(strict_types=1);
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Yaml\Yaml;

$root = $argv[1]; $pkg = $argv[2];
require $root.'/vendor/autoload.php';
require $pkg.'/src/Service/PaymentReceiptEmailFactory.php';
$tr = Yaml::parseFile($pkg.'/translations/messages.fr.yaml');
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($pkg.'/templates'), ['strict_variables' => true]);
$twig->addFilter(new Twig\TwigFilter('trans', fn ($k, $p = []) => strtr((string) ($tr[$k] ?? $k), $p)));
(new Dotenv())->bootEnv($root.'/.env');
$transport = Transport::fromDsn((string) ($_SERVER['MAILER_DSN'] ?? ''));
$to = 'info@ruelledadem.com'; $from = new Address($to, 'Ruelle d’Adem');
$send = function (Email $e) use ($transport) { $s = $transport->send($e); echo "OK ".$e->getSubject()." (".preg_replace('/.*queued as /', '', trim((string) $s?->getDebug() ? substr((string) $s->getDebug(), -40) : ''))."\n"; };

$order = (new App\Entity\Order())->setTotalCents(4500)->setPaidAt(new DateTimeImmutable('now'))
    ->setCartData([['tier_id' => 'begonias', 'quantity' => 3], ['tier_id' => 'begonias_vip', 'quantity' => 1, 'donor_name' => 'Famille Exemple']]);
$receipt = ['receipt_url' => 'https://pay.stripe.com/receipts/payment/EXEMPLE-TEST', 'amount_cents' => 4500, 'currency' => 'eur', 'livemode' => false,
  'customer_name' => 'Client Exemple', 'customer_email' => 'client.exemple@example.com', 'customer_address' => 'Rue Exemple 1, 1180 Uccle, BE',
  'payment_method' => 'Visa •••• 4242', 'session_id' => 'cs_test_EXEMPLE', 'payment_intent_id' => 'pi_test_EXEMPLE', 'charge_id' => 'ch_test_EXEMPLE',
  'lines' => [['title' => 'Bégonias', 'quantity' => 1, 'unit_amount_cents' => 1500, 'total_cents' => 1500],
              ['title' => 'Bégonias VIP', 'quantity' => 1, 'unit_amount_cents' => 3000, 'total_cents' => 3000, 'donor_name' => 'Famille Exemple']]];
$e = (new App\Service\PaymentReceiptEmailFactory($to, $twig))->create($order, $receipt);
$send($e->subject('[APERÇU 1/4] '.$e->getSubject()));

$msg = "Bonjour !\nJ'adore votre projet de ruelle fleurie.\nEst-ce qu'on peut venir aider samedi ?\nMerci, Marie";
$send((new Email())->from($from)->to($to)->replyTo('marie@example.com')->subject('[APERÇU 2/4] Contact - Marie Exemple')
    ->text($msg)->html($twig->render('emails/contact.html.twig', ['sender_name' => 'Marie Exemple (TEST)', 'sender_email' => 'marie@example.com', 'message' => $msg])));
$url = 'https://ruelledadem.com/fr/';
$send((new Email())->from($from)->to($to)->subject('[APERÇU 3/4] '.$tr['security.email_subject'])
    ->text(strtr($tr['security.email_text'], ['%url%' => $url]))->html($twig->render('emails/reset_password.html.twig', ['reset_url' => $url])));
$send((new Email())->from($from)->to($to)->subject('[APERÇU 4/4] '.$tr['newsletter.email_subject'])
    ->text(strtr($tr['newsletter.email_text'], ['%url%' => $url]))->html($twig->render('emails/newsletter_confirm.html.twig', ['confirm_url' => $url, 'unsubscribe_url' => $url])));
