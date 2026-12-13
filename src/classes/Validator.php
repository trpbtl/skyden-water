<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Validator
 * Server-side (PHP) validation, the layer that still protects the site when
 * someone turns JavaScript off or edits the HTML. The same rules are repeated
 * in HTML attributes and in assets/js/app.js for instant feedback, but this
 * class is the one that decides.
 *
 * Usage:
 *   $v = new Validator($_POST);
 *   $v->name('full_name', 'Full name')->email('email')->password('password', 'password_confirm');
 *   if ($v->fails()) { ... $v->errors() ... }
 *   $clean = $v->clean();   // trimmed, normalised values
 */

declare(strict_types=1);

final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function __construct(private array $input) {}

    // ---------------------------------------------------------------
    // Cleaning
    // ---------------------------------------------------------------

    /** Remove control characters, turn runs of whitespace into one space and trim the ends. */
    public static function cleanLine(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        if (!mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200D}\x{FEFF}]/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        return trim($value);
    }

    /** Like cleanLine but keeps single line breaks (for addresses, notes, descriptions). */
    public static function cleanMultiline(mixed $value): string
    {
        if (!is_scalar($value) || !mb_check_encoding((string) $value, 'UTF-8')) {
            return '';
        }
        $lines = preg_split('/\R/u', (string) $value) ?: [];
        $lines = array_filter(array_map([self::class, 'cleanLine'], $lines), fn ($l) => $l !== '');
        return implode("\n", $lines);
    }

    private function raw(string $field): mixed
    {
        return $this->input[$field] ?? null;
    }

    private function fail(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;   // keep the first error per field
        return $this;
    }

    // ---------------------------------------------------------------
    // Rules (each returns $this so calls can be chained)
    // ---------------------------------------------------------------

    /** Free text on one line, e.g. a business name or product name. */
    public function text(string $field, string $label, int $min, int $max, bool $required = true): self
    {
        $value = self::cleanLine($this->raw($field));
        $this->clean[$field] = $value === '' ? null : $value;
        if ($value === '') {
            return $required ? $this->fail($field, "$label is required (spaces alone don't count).") : $this;
        }
        $len = mb_strlen($value);
        if ($len < $min) {
            return $this->fail($field, "$label must be at least $min characters.");
        }
        if ($len > $max) {
            return $this->fail($field, "$label must be $max characters or fewer.");
        }
        if (!preg_match('/[\p{L}\p{N}]/u', $value)) {
            return $this->fail($field, "$label must contain letters or numbers, not only symbols.");
        }
        return $this;
    }

    /** Multi-line text such as an address or description. */
    public function multiline(string $field, string $label, int $min, int $max, bool $required = true): self
    {
        $value = self::cleanMultiline($this->raw($field));
        $this->clean[$field] = $value === '' ? null : $value;
        if ($value === '') {
            return $required ? $this->fail($field, "$label is required (spaces alone don't count).") : $this;
        }
        if (mb_strlen($value) < $min) {
            return $this->fail($field, "$label must be at least $min characters.");
        }
        if (mb_strlen($value) > $max) {
            return $this->fail($field, "$label must be $max characters or fewer.");
        }
        if (!preg_match('/\p{L}/u', $value)) {
            return $this->fail($field, "$label must contain words, not only numbers or symbols.");
        }
        return $this;
    }

    /** A person's name: letters, spaces, hyphens, apostrophes and dots; at least two letters. */
    public function personName(string $field, string $label = 'Name'): self
    {
        $this->text($field, $label, 2, 80);
        $value = $this->clean[$field];
        if ($value !== null && !isset($this->errors[$field])) {
            if (!preg_match("/^[\p{L}][\p{L} .'\-]*$/u", $value)) {
                $this->fail($field, "$label can only contain letters, spaces, hyphens (-), apostrophes (') and dots.");
            } elseif (preg_match_all('/\p{L}/u', $value) < 2) {
                $this->fail($field, "$label must contain at least two letters.");
            }
        }
        return $this;
    }

    /**
     * Email: valid format, a real-looking domain (has a dot and a letters-only
     * ending of 2+ characters), and the domain must exist in DNS when the
     * server can check it.
     */
    public function email(string $field, string $label = 'Email'): self
    {
        $value = mb_strtolower(self::cleanLine($this->raw($field)));
        $this->clean[$field] = $value;
        if ($value === '') {
            return $this->fail($field, "$label is required.");
        }
        if (mb_strlen($value) > 120 || str_contains($value, ' ')) {
            return $this->fail($field, "Enter a valid email address, like name@example.com.");
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail($field, "Enter a valid email address, like name@example.com.");
        }
        $domain = substr($value, strrpos($value, '@') + 1);
        if (!preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,24}$/', $domain)) {
            return $this->fail($field, "The part after @ doesn't look like a real email domain.");
        }
        if (in_array($domain, ['example.com', 'test.com', 'email.com', 'mailinator.com'], true)) {
            return $this->fail($field, "Please use your real email address.");
        }
        if (env('EMAIL_DNS_CHECK', '1') === '1' && function_exists('checkdnsrr')) {
            if (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
                return $this->fail($field, "We couldn't find the email domain \"$domain\". Check for typos.");
            }
        }
        return $this;
    }

    /** Ghana mobile number. Accepts 024 123 4567, +233 24 123 4567, 233241234567. Stored as 233XXXXXXXXX. */
    public function phone(string $field, string $label = 'Phone number', bool $required = true): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        if ($raw === '') {
            return $required ? $this->fail($field, "$label is required.") : $this;
        }
        if (!preg_match('/^\+?[\d\s\-()]+$/', $raw)) {
            return $this->fail($field, "$label can only contain digits (and an optional + at the start).");
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (preg_match('/^0(\d{9})$/', $digits, $m)) {
            $digits = '233' . $m[1];
        }
        if (!preg_match('/^233[2-5]\d{8}$/', $digits)) {
            return $this->fail($field, "Enter a Ghana number with 10 digits, like 024 123 4567.");
        }
        $this->clean[$field] = $digits;
        return $this;
    }

    /** New password + confirmation. Passwords are not trimmed, but may not start or end with a space. */
    public function password(string $field, string $confirmField): self
    {
        $value = $this->raw($field);
        $confirm = $this->raw($confirmField);
        if (!is_string($value) || $value === '') {
            return $this->fail($field, 'Password is required.');
        }
        if (trim($value) !== $value) {
            return $this->fail($field, 'Password cannot start or end with a space.');
        }
        if (mb_strlen($value) < 8) {
            return $this->fail($field, 'Password must be at least 8 characters.');
        }
        if (strlen($value) > 72) {
            return $this->fail($field, 'Password must be 72 characters or fewer.');
        }
        if (!preg_match('/\p{L}/u', $value) || !preg_match('/\d/', $value)) {
            return $this->fail($field, 'Password must include at least one letter and one number.');
        }
        if (!is_string($confirm) || $confirm === '') {
            return $this->fail($confirmField, 'Please type your password again.');
        }
        if (!hash_equals($value, $confirm)) {
            return $this->fail($confirmField, "Passwords don't match.");
        }
        $this->clean[$field] = $value;
        return $this;
    }

    /** Whole number between $min and $max. Rejects "3.5", "1e3", "abc", "-1". */
    public function integer(string $field, string $label, int $min, int $max, bool $required = true): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        if ($raw === '') {
            return $required ? $this->fail($field, "$label is required.") : $this;
        }
        if (!preg_match('/^\d+$/', $raw)) {
            return $this->fail($field, "$label must be a whole number.");
        }
        $n = (int) $raw;
        if (strlen(ltrim($raw, '0')) > 9 || $n < $min || $n > $max) {
            return $this->fail($field, "$label must be between $min and $max.");
        }
        $this->clean[$field] = $n;
        return $this;
    }

    /** Money amount with up to 2 decimal places. */
    public function money(string $field, string $label, float $min, float $max, bool $required = true): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        if ($raw === '') {
            return $required ? $this->fail($field, "$label is required.") : $this;
        }
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $raw)) {
            return $this->fail($field, "$label must be an amount like 25 or 25.50.");
        }
        $n = (float) $raw;
        if ($n < $min || $n > $max) {
            return $this->fail($field, sprintf('%s must be between %s and %s.', $label, number_format($min, 2), number_format($max, 2)));
        }
        $this->clean[$field] = round($n, 2);
        return $this;
    }

    /** A real calendar date (YYYY-MM-DD), optionally not before / not after a limit. */
    public function date(string $field, string $label, ?string $notBefore = null, ?string $notAfter = null): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        $d = DateTime::createFromFormat('!Y-m-d', $raw);
        if ($raw === '' || $d === false || $d->format('Y-m-d') !== $raw) {
            return $this->fail($field, "$label must be a valid date.");
        }
        if ($notBefore !== null && $raw < $notBefore) {
            return $this->fail($field, "$label cannot be before " . nice_date($notBefore) . '.');
        }
        if ($notAfter !== null && $raw > $notAfter) {
            return $this->fail($field, "$label cannot be after " . nice_date($notAfter) . '.');
        }
        $this->clean[$field] = $raw;
        return $this;
    }

    /** Value must be one of the allowed options (protects select boxes and radio buttons). */
    public function oneOf(string $field, string $label, array $allowed): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        if (!in_array($raw, array_map('strval', $allowed), true)) {
            return $this->fail($field, "Please choose a valid $label.");
        }
        $this->clean[$field] = $raw;
        return $this;
    }

    /** Hex colour like #1e40af. */
    public function color(string $field, string $label): self
    {
        $raw = self::cleanLine($this->raw($field));
        $this->clean[$field] = null;
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $raw)) {
            return $this->fail($field, "$label must be a colour like #1e40af.");
        }
        $this->clean[$field] = strtolower($raw);
        return $this;
    }

    /** Add a custom error (e.g. "email already registered"). */
    public function addError(string $field, string $message): self
    {
        return $this->fail($field, $message);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function clean(): array
    {
        return $this->clean;
    }

    /** Summary line for the flash message, e.g. "Please fix the 3 highlighted fields." */
    public function summary(): string
    {
        $n = count($this->errors);
        return $n === 1 ? 'Please fix the highlighted field.' : "Please fix the $n highlighted fields.";
    }
}
