<?php
declare(strict_types=1);
session_start();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';

// ================= KONFIGURACJA OGÓLNA =================
const DATA_FILE   = __DIR__ . '/santa_data.json';
const ADMIN_PIN   = ''; // Zmień na własny PIN organizatora
const BUDGET_INFO = '';

// ================= KONFIGURACJA SMTP =================
const SMTP_HOST       = '';          // np. smtp.gmail.com lub serwer z Twojego hostingu
const SMTP_PORT       = ;                       // 587 dla STARTTLS lub 465 dla SSL (SMTPS)
const SMTP_ENCRYPTION = '';                     // 'tls' (port 587) lub 'ssl' (port 465)
const SMTP_USER       = '';    // Login SMTP
const SMTP_PASS       = '';     // Hasło SMTP (dla Gmaila: 16-znakowe Hasło Aplikacji)
const SMTP_FROM_EMAIL = '';    // Adres nadawcy
const SMTP_FROM_NAME  = 'Secret Santa 🎅'; // Nazwa nadawcy

// ================= OBSŁUGA DANYCH =================
function loadData(): array {
    if (!file_exists(DATA_FILE)) {
        return [
            'drawn' => false,
            'participants' => []
        ];
    }
    return json_decode(file_get_contents(DATA_FILE), true) ?? ['drawn' => false, 'participants' => []];
}

function saveData(array $data): void {
    file_put_contents(DATA_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Znajduje ID uczestnika, który jest Tajnym Mikołajem dla podanego $targetId
 */
function findSantaIdForTarget(array $participants, string $targetId): ?string {
    foreach ($participants as $id => $p) {
        if (($p['target_id'] ?? null) === $targetId) {
            return (string)$id;
        }
    }
    return null;
}

// ================= WYSYŁKA E-MAIL (PHPMAILER) =================
function createMailer(): PHPMailer {
    if (!class_exists(PHPMailer::class)) {
        throw new RuntimeException('Brak biblioteki PHPMailer. Uruchom w terminalu: composer require phpmailer/phpmailer');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;

    $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
    return $mail;
}

function buildInviteEmailHtml(string $name, string $link, bool $isDrawn): string {
    $statusText = $isDrawn
        ? 'Losowanie już się odbyło! Kliknij poniższy przycisk, aby zobaczyć, komu kupujesz prezent w tym roku, sprawdzić listę życzeń lub napisać anonimową wiadomość.'
        : 'Zostałeś/aś dodany/a do tegorocznej zabawy Secret Santa! Kliknij poniższy przycisk, aby uzupełnić swoją listę życzeń. Pod tym samym linkiem po losowaniu pojawi się informacja, komu kupujesz prezent.';

    $safeName   = htmlspecialchars($name);
    $safeLink   = htmlspecialchars($link);
    $safeBudget = htmlspecialchars(BUDGET_INFO);

    return <<<HTML
    <div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; padding: 24px; border: 1px solid #eaeaea; border-radius: 12px; background-color: #ffffff;">
        <h2 style="color: #c0392b; margin-top: 0;">🎅 Cześć, {$safeName}!</h2>
        <p style="font-size: 16px; line-height: 1.5; color: #333;">{$statusText}</p>
        <p style="font-size: 15px; color: #555;">Ustalony budżet prezentowy: <strong>{$safeBudget}</strong></p>
        <div style="text-align: center; margin: 28px 0;">
            <a href="{$safeLink}" style="background-color: #27ae60; color: #ffffff; text-decoration: none; padding: 14px 24px; border-radius: 8px; font-weight: bold; font-size: 16px; display: inline-block;">
                🎁 Otwórz swój tajny panel
            </a>
        </div>
        <p style="font-size: 13px; color: #777; border-top: 1px solid #eee; padding-top: 14px;">
            Twój indywidualny link (nie udostępniaj go nikomu):<br>
            <a href="{$safeLink}" style="color: #c0392b;">{$safeLink}</a>
        </p>
    </div>
    HTML;
}

function buildChatNotificationEmailHtml(string $recipientName, string $senderRoleLabel, string $messageText, string $link): string {
    $safeRecipient = htmlspecialchars($recipientName);
    $safeSender    = htmlspecialchars($senderRoleLabel);
    $safeMessage   = nl2br(htmlspecialchars($messageText));
    $safeLink      = htmlspecialchars($link);

    return <<<HTML
    <div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; padding: 24px; border: 1px solid #eaeaea; border-radius: 12px; background-color: #ffffff;">
        <h2 style="color: #c0392b; margin-top: 0;">💬 Nowa anonimowa wiadomość!</h2>
        <p style="font-size: 15px; color: #333;">Cześć <strong>{$safeRecipient}</strong>, masz nową wiadomość w czacie Secret Santa.</p>
        <p style="font-size: 14px; color: #555; margin-bottom: 6px;">Nadawca: <strong>{$safeSender}</strong></p>
        <div style="background-color: #fdf2e9; border-left: 4px solid #c0392b; padding: 14px 18px; border-radius: 6px; font-size: 15px; color: #2c3e50; margin: 12px 0 24px 0;">
            {$safeMessage}
        </div>
        <div style="text-align: center; margin: 24px 0;">
            <a href="{$safeLink}" style="background-color: #2980b9; color: #ffffff; text-decoration: none; padding: 12px 22px; border-radius: 8px; font-weight: bold; font-size: 15px; display: inline-block;">
                ✍️ Odpowiedz w tajnym panelu
            </a>
        </div>
        <p style="font-size: 12px; color: #888; border-top: 1px solid #eee; padding-top: 12px;">
            Uwaga: Nie odpowiadaj bezpośrednio na tego maila – użyj przycisku powyżej, aby zachować pełną anonimowość!
        </p>
    </div>
    HTML;
}

// ================= ALGORYTM LOSOWANIA (BACKTRACKING) =================
function performDraw(array $participants): ?array {
    $ids = array_keys($participants);
    if (count($ids) < 2) {
        return null;
    }

    $assigned = [];
    $usedTargets = [];

    $solve = function (int $index) use (&$solve, $ids, $participants, &$assigned, &$usedTargets): bool {
        if ($index === count($ids)) {
            return true;
        }

        $giverId = $ids[$index];
        $giver = $participants[$giverId];

        $candidates = $ids;
        shuffle($candidates);

        foreach ($candidates as $receiverId) {
            if ($giverId === $receiverId) {
                continue;
            }
            if (!empty($usedTargets[$receiverId])) {
                continue;
            }
            $receiver = $participants[$receiverId];
            if ($giver['group'] !== '' && $giver['group'] === $receiver['group']) {
                continue;
            }

            $assigned[$giverId] = $receiverId;
            $usedTargets[$receiverId] = true;

            if ($solve($index + 1)) {
                return true;
            }

            unset($assigned[$giverId], $usedTargets[$receiverId]);
        }

        return false;
    };

    if ($solve(0)) {
        foreach ($assigned as $giverId => $receiverId) {
            $participants[$giverId]['target_id'] = $receiverId;
            $participants[$giverId]['thread']    = []; // Czat między tym Mikołajem a jego wylosowaną osobą
        }
        return $participants;
    }

    return null;
}

// ================= LOGIKA KONTROLERA =================
$data    = loadData();
$message = '';
$error   = '';
$token   = $_GET['token'] ?? null;
$isAdmin = $_SESSION['is_admin'] ?? false;
$baseUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');

// Wyszukiwanie zalogowanego uczestnika po tokenie w URL
$currentParticipantId = null;
if ($token) {
    foreach ($data['participants'] as $id => $p) {
        if ($p['token'] === $token) {
            $currentParticipantId = (string)$id;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        if (($_POST['pin'] ?? '') === ADMIN_PIN) {
            $_SESSION['is_admin'] = true;
            $isAdmin = true;
        } else {
            $error = 'Nieprawidłowy kod PIN.';
        }
    }

    if ($action === 'logout') {
        $_SESSION['is_admin'] = false;
        $isAdmin = false;
    }

    // Akcje organizatora
    if ($isAdmin) {
        if ($action === 'add_participant' && !$data['drawn']) {
            $name  = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $group = trim($_POST['group'] ?? '');

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Podaj poprawne imię oraz prawidłowy adres e-mail.';
            } else {
                $id = uniqid('u_');
                $data['participants'][$id] = [
                    'id'         => $id,
                    'name'       => $name,
                    'email'      => $email,
                    'group'      => $group,
                    'token'      => bin2hex(random_bytes(8)),
                    'wishlist'   => '',
                    'target_id'  => null,
                    'email_sent' => false,
                    'thread'     => []
                ];
                saveData($data);
                $message = "Dodano uczestnika: " . htmlspecialchars($name);
            }
        }

        if ($action === 'delete_participant' && !$data['drawn']) {
            $delId = $_POST['id'] ?? '';
            unset($data['participants'][$delId]);
            saveData($data);
        }

        if ($action === 'draw' && !$data['drawn']) {
            $result = performDraw($data['participants']);
            if ($result !== null) {
                $data['participants'] = $result;
                $data['drawn'] = true;
                saveData($data);
                $message = 'Losowanie zakończone sukcesem! Możesz teraz rozesłać powiadomienia e-mail.';
            } else {
                $error = 'Nie udało się przeprowadzić losowania. Sprawdź grupy wykluczeń.';
            }
        }

        if ($action === 'send_single_email') {
            $targetUserId = $_POST['id'] ?? '';
            if (isset($data['participants'][$targetUserId])) {
                try {
                    $p = &$data['participants'][$targetUserId];
                    $link = $baseUrl . '?token=' . urlencode($p['token']);

                    $mail = createMailer();
                    $mail->addAddress($p['email'], $p['name']);
                    $mail->isHTML(true);
                    $mail->Subject = $data['drawn']
                        ? '🎄 Wyniki losowania Secret Santa czekają!'
                        : '🎅 Zaproszenie do rodzinnego Secret Santa';
                    $mail->Body    = buildInviteEmailHtml($p['name'], $link, $data['drawn']);
                    $mail->AltBody = "Cześć {$p['name']}! Twój tajny link do Secret Santa: {$link}";

                    $mail->send();
                    $p['email_sent'] = true;
                    unset($p);
                    saveData($data);
                    $message = 'Wysłano wiadomość e-mail do: ' . htmlspecialchars($data['participants'][$targetUserId]['name']);
                } catch (\Throwable $e) {
                    $error = 'Błąd wysyłki SMTP: ' . $e->getMessage();
                }
            }
        }

        if ($action === 'send_all_emails') {
            try {
                $mail = createMailer();
                $mail->SMTPKeepAlive = true;
                $mail->isHTML(true);
                $mail->Subject = $data['drawn']
                    ? '🎄 Wyniki losowania Secret Santa czekają!'
                    : '🎅 Zaproszenie do rodzinnego Secret Santa';

                $sentCount = 0;
                foreach ($data['participants'] as &$p) {
                    if (empty($p['email'])) {
                        continue;
                    }
                    $link = $baseUrl . '?token=' . urlencode($p['token']);
                    $mail->clearAddresses();
                    $mail->addAddress($p['email'], $p['name']);
                    $mail->Body    = buildInviteEmailHtml($p['name'], $link, $data['drawn']);
                    $mail->AltBody = "Cześć {$p['name']}! Twój tajny link do Secret Santa: {$link}";

                    $mail->send();
                    $p['email_sent'] = true;
                    $sentCount++;
                }
                unset($p);
                $mail->smtpClose();
                saveData($data);
                $message = "Pomyślnie wysłano wiadomości e-mail do {$sentCount} uczestników!";
            } catch (\Throwable $e) {
                $error = 'Błąd podczas masowej wysyłki SMTP: ' . $e->getMessage();
            }
        }

        if ($action === 'reset') {
            foreach ($data['participants'] as &$p) {
                $p['target_id']  = null;
                $p['email_sent'] = false;
                $p['thread']     = [];
            }
            unset($p);
            $data['drawn'] = false;
            saveData($data);
            $message = 'Wyniki losowania, czaty oraz statusy wysyłki zostały zresetowane.';
        }
    }

    // Akcje uczestnika (lista życzeń oraz anonimowy czat)
    if ($currentParticipantId !== null) {
        // 1. Zapis listy życzeń
        if ($action === 'save_wishlist') {
            $data['participants'][$currentParticipantId]['wishlist'] = trim($_POST['wishlist'] ?? '');
            saveData($data);
            $message = 'Twoja lista życzeń została zapisana!';
        }

        // 2. Wysłanie anonimowej wiadomości w czacie
        if ($action === 'send_chat_message' && $data['drawn']) {
            $chatType = $_POST['chat_type'] ?? ''; // 'to_target' lub 'to_santa'
            $text     = trim($_POST['message'] ?? '');

            if ($text === '') {
                $error = 'Treść wiadomości nie może być pusta.';
            } else {
                $me = $data['participants'][$currentParticipantId];

                if ($chatType === 'to_target') {
                    // Piszę jako Mikołaj do wylosowanej przeze mnie osoby
                    $targetId = $me['target_id'] ?? null;
                    if ($targetId && isset($data['participants'][$targetId])) {
                        $recipient = $data['participants'][$targetId];
                        $data['participants'][$currentParticipantId]['thread'][] = [
                            'sender' => 'santa',
                            'text'   => $text,
                            'time'   => date('d.m H:i')
                        ];
                        saveData($data);

                        // Powiadomienie e-mail do wylosowanej osoby
                        try {
                            $recipientLink = $baseUrl . '?token=' . urlencode($recipient['token']);
                            $mail = createMailer();
                            $mail->addAddress($recipient['email'], $recipient['name']);
                            $mail->isHTML(true);
                            $mail->Subject = '🎅 Twój Tajny Mikołaj wysłał Ci anonimową wiadomość!';
                            $mail->Body    = buildChatNotificationEmailHtml(
                                $recipient['name'],
                                'Twój Tajny Mikołaj 🎅',
                                $text,
                                $recipientLink
                            );
                            $mail->AltBody = "Masz nową wiadomość od swojego Tajnego Mikołaja: \"{$text}\". Odpowiedz tutaj: {$recipientLink}";
                            $mail->send();
                            $message = 'Wiadomość wysłana! Wylosowana osoba otrzymała powiadomienie e-mail.';
                        } catch (\Throwable $e) {
                            $error = 'Wiadomość została zapisana w czacie, ale nie udało się wysłać powiadomienia e-mail: ' . $e->getMessage();
                        }
                    }
                } elseif ($chatType === 'to_santa') {
                    // Piszę jako Obdarowywany do swojego Tajnego Mikołaja
                    $mySantaId = findSantaIdForTarget($data['participants'], $currentParticipantId);
                    if ($mySantaId && isset($data['participants'][$mySantaId])) {
                        $santa = $data['participants'][$mySantaId];
                        $data['participants'][$mySantaId]['thread'][] = [
                            'sender' => 'target',
                            'text'   => $text,
                            'time'   => date('d.m H:i')
                        ];
                        saveData($data);

                        // Powiadomienie e-mail do mojego Mikołaja (bez zdradzania imienia w temacie na ekranie blokady)
                        try {
                            $santaLink = $baseUrl . '?token=' . urlencode($santa['token']);
                            $mail = createMailer();
                            $mail->addAddress($santa['email'], $santa['name']);
                            $mail->isHTML(true);
                            $mail->Subject = '🎁 Nowa wiadomość od osoby, której kupujesz prezent!';
                            $mail->Body    = buildChatNotificationEmailHtml(
                                $santa['name'],
                                'Osoba, którą wylosowałeś/aś 🎁',
                                $text,
                                $santaLink
                            );
                            $mail->AltBody = "Masz nową wiadomość od wylosowanej osoby: \"{$text}\". Zobacz w panelu: {$santaLink}";
                            $mail->send();
                            $message = 'Wiadomość wysłana! Twój Tajny Mikołaj otrzymał powiadomienie e-mail.';
                        } catch (\Throwable $e) {
                            $error = 'Wiadomość została zapisana w czacie, ale nie udało się wysłać powiadomienia e-mail: ' . $e->getMessage();
                        }
                    }
                }
            }
        }
    }
}

$currentParticipant = $currentParticipantId !== null ? $data['participants'][$currentParticipantId] : null;
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secret Santa 🎄</title>
    <style>
        :root { --red: #c0392b; --green: #27ae60; --blue: #2980b9; --bg: #f8f9fa; --card: #ffffff; }
        body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: #2c3e50; max-width: 900px; margin: 2rem auto; padding: 0 1rem; line-height: 1.5; }
        .card { background: var(--card); border-radius: 12px; padding: 1.5rem; box-shadow: 0 4px 12px rgba(0,0,0,0.06); margin-bottom: 1.5rem; }
        h1, h2, h3 { margin-top: 0; }
        h1, h2 { color: var(--red); }
        .badge { display: inline-block; background: #eee; padding: 0.2rem 0.6rem; border-radius: 6px; font-size: 0.8rem; }
        .badge.sent { background: #d4edda; color: #155724; }
        .badge.unsent { background: #fff3cd; color: #856404; }
        input[type="text"], input[type="email"], input[type="password"], textarea { width: 100%; padding: 0.6rem; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; margin-bottom: 0.8rem; font-size: 0.95rem; font-family: inherit; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0.8rem; }
        .chat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        @media (max-width: 720px) { .form-grid, .chat-grid { grid-template-columns: 1fr; } }
        button { background: var(--red); color: #fff; border: none; padding: 0.6rem 1.1rem; border-radius: 6px; cursor: pointer; font-size: 0.9rem; font-weight: 600; }
        button.secondary { background: #7f8c8d; }
        button.success { background: var(--green); }
        button.info { background: var(--blue); }
        .alert { padding: 0.8rem 1rem; border-radius: 6px; margin-bottom: 1rem; }
        .alert.ok { background: #d4edda; color: #155724; }
        .alert.err { background: #f8d7da; color: #721c24; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; font-size: 0.92rem; }
        th, td { text-align: left; padding: 0.6rem; border-bottom: 1px solid #eee; }
        .target-box { background: #fdf2e9; border: 2px dashed var(--red); padding: 1.2rem; border-radius: 8px; text-align: center; margin: 1rem 0; }
        .target-name { font-size: 1.6rem; font-weight: bold; color: var(--red); }
        .wishlist-preview { background: #f1f8e9; padding: 1rem; border-radius: 8px; white-space: pre-wrap; }
        .actions-bar { display: flex; gap: 0.8rem; flex-wrap: wrap; margin-top: 1.5rem; }

        /* Style dla anonimowego czatu */
        .chat-box { background: #f4f6f8; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.9rem; height: 260px; overflow-y: auto; margin-bottom: 0.9rem; display: flex; flex-direction: column; gap: 0.6rem; }
        .chat-empty { color: #7f8c8d; font-size: 0.9rem; text-align: center; margin: auto 0; font-style: italic; }
        .msg { max-width: 82%; padding: 0.55rem 0.85rem; border-radius: 10px; font-size: 0.92rem; line-height: 1.4; word-wrap: break-word; }
        .msg.mine { align-self: flex-end; background: var(--blue); color: #fff; border-bottom-right-radius: 2px; }
        .msg.theirs { align-self: flex-start; background: #ffffff; color: #2c3e50; border: 1px solid #dfe4ea; border-bottom-left-radius: 2px; }
        .msg-meta { font-size: 0.72rem; opacity: 0.8; margin-bottom: 0.2rem; font-weight: 600; }
        .msg-text { white-space: pre-wrap; }
    </style>
</head>
<body>

    <h1>🎅 Secret Santa</h1>
    <p>Budżet prezentowy: <strong><?= htmlspecialchars(BUDGET_INFO) ?></strong></p>

    <?php if ($message): ?>
        <div class="alert ok"><?= $message ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($currentParticipant): ?>
        <!-- ================= WIDOK UCZESTNIKA ================= -->
        <div class="card">
            <h2>Cześć, <?= htmlspecialchars($currentParticipant['name']) ?>! 🎁</h2>
            <?php if (!$data['drawn']): ?>
                <p>Losowanie jeszcze się nie odbyło. Uzupełnij swoją listę życzeń poniżej, a po losowaniu pod tym samym linkiem sprawdzisz, komu kupujesz prezent oraz porozmawiasz na anonimowym czacie!</p>
            <?php else: ?>
                <?php $target = $data['participants'][$currentParticipant['target_id']] ?? null; ?>
                <?php if ($target): ?>
                    <p>W tegorocznym losowaniu kupujesz prezent dla:</p>
                    <div class="target-box">
                        <div class="target-name"><?= htmlspecialchars($target['name']) ?></div>
                    </div>
                    <h3>📋 Lista życzeń osoby, którą wylosowałeś/aś:</h3>
                    <?php if ($target['wishlist'] !== ''): ?>
                        <div class="wishlist-preview"><?= htmlspecialchars($target['wishlist']) ?></div>
                    <?php else: ?>
                        <p><em>Ta osoba nie wpisała jeszcze swoich marzeń prezentowych. Możesz wysłać jej anonimowe pytanie w czacie poniżej!</em></p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($data['drawn'] && isset($target)): ?>
            <?php
            // Wątek 1: Rozmowa ze swoją wylosowaną osobą (ja jestem Mikołajem)
            $threadWithTarget = $currentParticipant['thread'] ?? [];

            // Wątek 2: Rozmowa z moim Tajnym Mikołajem (ktoś inny wylosował mnie)
            $mySantaId = findSantaIdForTarget($data['participants'], $currentParticipant['id']);
            $threadWithMySanta = ($mySantaId && isset($data['participants'][$mySantaId]))
                ? ($data['participants'][$mySantaId]['thread'] ?? [])
                : [];
            ?>
            <!-- ================= DWUKIERUNKOWY ANONIMOWY CZAT ================= -->
            <div class="chat-grid">
                <!-- Kolumna 1: Czat jako Mikołaj do wylosowanej osoby -->
                <div class="card">
                    <h2>🕵️ Czat z: <?= htmlspecialchars($target['name']) ?></h2>
                    <p style="font-size: 0.88rem; color: #555;">
                        Piszesz <strong>anonimowo jako Tajny Mikołaj</strong>. Dopytaj o rozmiar, kolor lub wymarzony prezent!
                    </p>

                    <div class="chat-box">
                        <?php if (empty($threadWithTarget)): ?>
                            <div class="chat-empty">Brak wiadomości. Napisz jako pierwszy, a <?= htmlspecialchars($target['name']) ?> otrzyma powiadomienie na e-mail!</div>
                        <?php else: ?>
                            <?php foreach ($threadWithTarget as $m): ?>
                                <?php $isMine = ($m['sender'] === 'santa'); ?>
                                <div class="msg <?= $isMine ? 'mine' : 'theirs' ?>">
                                    <div class="msg-meta">
                                        <?= $isMine ? 'Ty (jako Mikołaj 🎅)' : htmlspecialchars($target['name']) ?> • <?= htmlspecialchars($m['time']) ?>
                                    </div>
                                    <div class="msg-text"><?= htmlspecialchars($m['text']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <form method="post">
                        <input type="hidden" name="action" value="send_chat_message">
                        <input type="hidden" name="chat_type" value="to_target">
                        <textarea name="message" rows="2" placeholder="Zadaj anonimowe pytanie dla: <?= htmlspecialchars($target['name']) ?>..." required></textarea>
                        <button type="submit" class="info" style="width:100%;">✉️ Wyślij anonimowo jako Mikołaj</button>
                    </form>
                </div>

                <!-- Kolumna 2: Czat z własnym Tajnym Mikołajem -->
                <div class="card">
                    <h2>🎅 Czat z Twoim Mikołajem</h2>
                    <p style="font-size: 0.88rem; color: #555;">
                        Tutaj może napisać do Ciebie osoba, która <strong>wylosowała Ciebie</strong>. Możesz też sam/a zostawić jej wskazówkę!
                    </p>

                    <div class="chat-box">
                        <?php if (empty($threadWithMySanta)): ?>
                            <div class="chat-empty">Twój Tajny Mikołaj jeszcze o nic nie pytał. Możesz wysłać mu podpowiedź!</div>
                        <?php else: ?>
                            <?php foreach ($threadWithMySanta as $m): ?>
                                <?php $isMine = ($m['sender'] === 'target'); ?>
                                <div class="msg <?= $isMine ? 'mine' : 'theirs' ?>">
                                    <div class="msg-meta">
                                        <?= $isMine ? 'Ty' : 'Twój Tajny Mikołaj 🎅' ?> • <?= htmlspecialchars($m['time']) ?>
                                    </div>
                                    <div class="msg-text"><?= htmlspecialchars($m['text']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <form method="post">
                        <input type="hidden" name="action" value="send_chat_message">
                        <input type="hidden" name="chat_type" value="to_santa">
                        <textarea name="message" rows="2" placeholder="Napisz wiadomość do swojego Tajnego Mikołaja..." required></textarea>
                        <button type="submit" class="success" style="width:100%;">💬 Wyślij do swojego Mikołaja</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>✍️ Twoja własna lista życzeń</h2>
            <form method="post">
                <input type="hidden" name="action" value="save_wishlist">
                <textarea name="wishlist" rows="4" placeholder="Napisz podpowiedzi dla swojego Mikołaja..."><?= htmlspecialchars($currentParticipant['wishlist']) ?></textarea>
                <button type="submit" class="success">Zapisz listę życzeń</button>
            </form>
        </div>

    <?php else: ?>
        <!-- ================= WIDOK ORGANIZATORA ================= -->
        <?php if (!$isAdmin): ?>
            <div class="card">
                <h2>🔐 Panel Organizatora</h2>
                <form method="post">
                    <input type="hidden" name="action" value="login">
                    <label>Podaj PIN organizatora:</label>
                    <input type="password" name="pin" required>
                    <button type="submit">Zaloguj</button>
                </form>
            </div>
        <?php else: ?>
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <h2>⚙️ Zarządzanie losowaniem i wysyłką</h2>
                    <form method="post" style="margin:0;">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="secondary">Wyloguj</button>
                    </form>
                </div>

                <?php if (!$data['drawn']): ?>
                    <form method="post" style="margin-top: 1rem;">
                        <input type="hidden" name="action" value="add_participant">
                        <div class="form-grid">
                            <div>
                                <label><strong>Imię:</strong></label>
                                <input type="text" name="name" placeholder="np. Ciocia Kasia" required>
                            </div>
                            <div>
                                <label><strong>Adres e-mail:</strong></label>
                                <input type="email" name="email" placeholder="kasia@example.com" required>
                            </div>
                            <div>
                                <label><strong>Grupa wykluczeń (opcjonalnie):</strong></label>
                                <input type="text" name="group" placeholder="np. para1">
                            </div>
                        </div>
                        <button type="submit">➕ Dodaj osobę</button>
                    </form>
                <?php endif; ?>

                <h3>Lista uczestników (<?= count($data['participants']) ?>)</h3>
                <?php if (empty($data['participants'])): ?>
                    <p>Brak dodanych osób.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Imię</th>
                                <th>E-mail</th>
                                <th>Grupa</th>
                                <th>Status e-mail</th>
                                <th>Akcje</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['participants'] as $p): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                                    <td><?= htmlspecialchars($p['email'] ?? '-') ?></td>
                                    <td>
                                        <?= $p['group'] !== '' ? '<span class="badge">' . htmlspecialchars($p['group']) . '</span>' : '-' ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['email_sent'])): ?>
                                            <span class="badge sent">✓ Wysłano</span>
                                        <?php else: ?>
                                            <span class="badge unsent">Oczekuje</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="display:flex; gap:0.4rem;">
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="action" value="send_single_email">
                                            <input type="hidden" name="id" value="<?= htmlspecialchars($p['id']) ?>">
                                            <button type="submit" class="info" style="padding:0.3rem 0.6rem;">✉️ Wyślij</button>
                                        </form>
                                        <?php if (!$data['drawn']): ?>
                                            <form method="post" style="margin:0;">
                                                <input type="hidden" name="action" value="delete_participant">
                                                <input type="hidden" name="id" value="<?= htmlspecialchars($p['id']) ?>">
                                                <button type="submit" class="secondary" style="padding:0.3rem 0.6rem;">Usuń</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="actions-bar">
                        <?php if (!$data['drawn']): ?>
                            <form method="post">
                                <input type="hidden" name="action" value="draw">
                                <button type="submit" class="success">🎲 1. Przeprowadź losowanie</button>
                            </form>
                        <?php endif; ?>

                        <form method="post" onsubmit="return confirm('Wysłać wiadomości e-mail z tajnymi linkami do wszystkich uczestników?');">
                            <input type="hidden" name="action" value="send_all_emails">
                            <button type="submit" class="info">
                                📨 <?= $data['drawn'] ? '2. Wyślij wyniki wszystkim na e-mail' : 'Wyślij zaproszenia do wpisania list życzeń' ?>
                            </button>
                        </form>

                        <?php if ($data['drawn']): ?>
                            <form method="post" onsubmit="return confirm('Na pewno zresetować wyniki losowania i wyczyścić czaty?');">
                                <input type="hidden" name="action" value="reset">
                                <button type="submit" class="secondary">🔄 Resetuj losowanie</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

</body>
</html>