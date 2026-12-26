# 🎅 Secret Santa PL

Prosta, samodzielna aplikacja webowa w **PHP** do organizacji losowania prezentów (Secret Santa) z obsługą grup wykluczeń, wysyłką powiadomień przez **PHPMailer (SMTP)**, listami życzeń oraz **dwukierunkowym anonimowym czatem** między Mikołajem a wylosowaną osobą.

## ✨ Funkcje

- **Panel organizatora (chroniony PIN-em)**:
  - dodawanie i usuwanie uczestników (imię, e-mail, opcjonalna grupa wykluczeń),
  - losowanie z algorytmem *backtracking* (brak wylosowania samego siebie oraz unikanie par z tej samej grupy),
  - wysyłka zaproszeń i wyników losowania (pojedynczo lub masowo przez SMTP),
  - resetowanie losowania, czatów oraz statusów wysyłki.
- **Panel uczestnika (dostęp przez unikalny token w URL)**:
  - podgląd wylosowanej osoby oraz jej listy życzeń,
  - edycja własnej listy życzeń,
  - **dwukierunkowy anonimowy czat** (jako Mikołaj do wylosowanej osoby oraz jako obdarowywany do swojego Mikołaja) z powiadomieniami e-mail.
- **Przechowywanie danych w JSON** — brak konieczności konfiguracji bazy danych (`santa_data.json` tworzony automatycznie).

## 📁 Struktura projektu

- `index.php` — główny skrypt aplikacji (logika kontrolera, losowanie, wysyłka e-maili, widoki HTML/CSS).
- `PHPMailer/` — dołączona biblioteka PHPMailer wraz z polskim tłumaczeniem (`language/phpmailer.lang-pl.php`) oraz źródłami w `src/`.
- `santa_data.json` — plik danych generowany w trakcie działania aplikacji (nie powinien trafiać do repozytorium).

## 🚀 Instalacja i konfiguracja

1. Wrzuć pliki na serwer obsługujący **PHP 8+** (z włączonymi rozszerzeniami do obsługi sesji, JSON oraz połączeń SMTP/OpenSSL).
2. Upewnij się, że katalog aplikacji ma prawa zapisu dla serwera WWW (aby utworzyć i aktualizować `santa_data.json`).
3. Otwórz `index.php` i uzupełnij stałe konfiguracyjne:
   - `ADMIN_PIN` — własny PIN organizatora,
   - `BUDGET_INFO` — informacja o budżecie prezentowym,
   - `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION` (`tls` / `ssl`), `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME`.
4. Wejdź na adres `index.php`, zaloguj się PIN-em i dodaj uczestników.

## 📄 Licencja

Kod aplikacji: do uzupełnienia (np. MIT). Dołączona biblioteka **PHPMailer** posiada własną licencję (LGPL-2.1).
