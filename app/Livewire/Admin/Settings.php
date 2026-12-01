<?php

namespace App\Livewire\Admin;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class Settings extends Component
{
    use WithFileUploads;

    public string $appName;
    public string $appDescription;
    public string $reportFooter;
    public bool $maintenanceMode = false;
    public $logo;
    #[Locked]
    public ?string $logoPath = null;

    public bool $recaptchaEnabled = false;
    public string $recaptchaSiteKey = '';
    public string $recaptchaSecretKey = '';
    public int $overdueDays = 2;

    public string $labNumberPrefix = '';
    public int $labNumberNext = 1001;
    public int $labNumberPadding = 0;
    public bool $labNumberIncludeYear = false;

    // SMTP / Email Settings
    public string $mailMailer = 'smtp';
    public string $mailHost = '';
    public int $mailPort = 587;
    public string $mailUsername = '';
    public string $mailPassword = '';
    public string $mailEncryption = 'tls';
    public string $mailFromAddress = '';
    public string $mailFromName = '';
    public string $testEmailRecipient = '';
    public ?string $testEmailStatus = null;
    public ?string $testEmailMessage = null;

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('Admin'), 403);
    }

    public function mount()
    {
        $this->authorizeAdmin();
        $this->appName = setting('app_name', config('app.name'));
        $this->appDescription = setting('app_description', '');
        $this->reportFooter = setting('report_footer', '');
        $this->maintenanceMode = setting('maintenance_mode', false);
        $this->logoPath = setting('logo_path', '');
        $this->recaptchaEnabled = setting('recaptcha_enabled', false);
        $this->recaptchaSiteKey = setting('recaptcha_site_key', '');
        // Never expose stored secrets in Livewire snapshot; leave blank unless updating
        $this->recaptchaSecretKey = '';
        $this->overdueDays = (int) setting('overdue_days', 2);
        $this->labNumberPrefix = setting('lab_number_prefix', '');
        $this->labNumberNext = (int) setting('lab_number_next', 1001);
        $this->labNumberPadding = (int) setting('lab_number_padding', 0);
        $this->labNumberIncludeYear = (bool) setting('lab_number_include_year', false);

        // SMTP
        $this->mailMailer = setting('mail_mailer', 'smtp');
        $this->mailHost = setting('mail_host', '');
        $this->mailPort = (int) setting('mail_port', 587);
        $this->mailUsername = setting('mail_username', '');
        $this->mailPassword = '';
        $this->mailEncryption = setting('mail_encryption', 'tls');
        $this->mailFromAddress = setting('mail_from_address', '');
        $this->mailFromName = setting('mail_from_name', '');
    }

    public function getLabNumberPreviewProperty(): string
    {
        $prefix = trim($this->labNumberPrefix);
        $padding = max(0, (int) $this->labNumberPadding);
        $numStr = $padding > 0 ? str_pad((string) max(1, $this->labNumberNext), $padding, '0', STR_PAD_LEFT) : (string) max(1, $this->labNumberNext);
        $yearPart = $this->labNumberIncludeYear ? date('Y') . '-' : '';
        return "{$prefix}{$yearPart}{$numStr}";
    }

    public function updatedLogo()
    {
        $this->authorizeAdmin();
        $this->validate(['logo' => 'image|mimes:png,jpg,jpeg,webp|max:1024']);
    }

    public function removeLogo()
    {
        $this->authorizeAdmin();
        $currentLogo = setting('logo_path', '');
        if ($currentLogo && str_starts_with($currentLogo, 'logos/') && !str_contains($currentLogo, '..')) {
            Storage::disk('public')->delete($currentLogo);
        }
        $this->logoPath = '';
        $this->logo = null;
        forget_setting('logo_path');
        \App\Models\Setting::where('key', 'logo_path')->delete();
    }

    public function save()
    {
        $this->authorizeAdmin();
        $this->validate([
            'overdueDays' => 'integer|min:1|max:365',
            'labNumberPrefix' => 'nullable|string|max:20',
            'labNumberNext' => 'required|integer|min:1',
            'labNumberPadding' => 'nullable|integer|min:0|max:10',
            'mailMailer' => 'required|in:smtp,sendmail,log',
            'mailHost' => 'nullable|string|max:255',
            'mailPort' => 'required|integer|between:1,65535',
            'mailEncryption' => 'required|in:tls,ssl,none',
            'mailFromAddress' => 'nullable|email|max:255',
        ]);
        if ($this->logo) {
            $this->validate(['logo' => 'image|mimes:png,jpg,jpeg,webp|max:1024']);
            $path = $this->logo->store('logos', 'public');
            $oldLogo = setting('logo_path', '');
            if ($oldLogo && str_starts_with($oldLogo, 'logos/') && !str_contains($oldLogo, '..')) {
                Storage::disk('public')->delete($oldLogo);
            }
            $this->logoPath = $path;
        }

        set_setting('app_name', $this->appName);
        set_setting('app_description', $this->appDescription);
        set_setting('report_footer', $this->reportFooter);
        set_setting('maintenance_mode', $this->maintenanceMode);
        set_setting('logo_path', $this->logoPath);
        set_setting('recaptcha_enabled', $this->recaptchaEnabled);
        set_setting('recaptcha_site_key', $this->recaptchaSiteKey);
        if (trim($this->recaptchaSecretKey) !== '') {
            set_setting('recaptcha_secret_key', trim($this->recaptchaSecretKey));
        }
        set_setting('overdue_days', $this->overdueDays);
        set_setting('lab_number_prefix', trim($this->labNumberPrefix));
        set_setting('lab_number_next', $this->labNumberNext);
        set_setting('lab_number_padding', (int) $this->labNumberPadding);
        set_setting('lab_number_include_year', $this->labNumberIncludeYear ? '1' : '0');

        // Save SMTP settings
        set_setting('mail_mailer', $this->mailMailer ?: 'smtp');
        set_setting('mail_host', trim($this->mailHost));
        set_setting('mail_port', (int) $this->mailPort);
        set_setting('mail_username', trim($this->mailUsername));
        if ($this->mailPassword !== '') {
            set_setting('mail_password', 'encrypted:' . Crypt::encryptString($this->mailPassword));
        }
        set_setting('mail_encryption', $this->mailEncryption);
        set_setting('mail_from_address', trim($this->mailFromAddress));
        set_setting('mail_from_name', trim($this->mailFromName));

        session()->flash('success', 'Settings saved successfully.');
        return redirect()->route('admin.settings');
    }

    public function sendTestEmail()
    {
        $this->authorizeAdmin();
        $this->validate([
            'testEmailRecipient' => 'required|email',
            'mailHost' => 'required|string|max:255',
            'mailPort' => 'required|integer|between:1,65535',
        ]);

        $host = trim($this->mailHost);
        $resolvedIp = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (filter_var($resolvedIp, FILTER_VALIDATE_IP) && !filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $this->testEmailStatus = 'error';
            $this->testEmailMessage = 'SMTP host resolves to a restricted/private IP address.';
            return;
        }

        $effectivePassword = $this->mailPassword;
        if ($effectivePassword === '') {
            $storedPass = setting('mail_password', '');
            if (is_string($storedPass) && str_starts_with($storedPass, 'encrypted:')) {
                try {
                    $effectivePassword = Crypt::decryptString(substr($storedPass, 10));
                } catch (\Throwable $e) {
                    $effectivePassword = '';
                }
            } else {
                $effectivePassword = (string) $storedPass;
            }
        }

        $this->testEmailStatus = null;
        $this->testEmailMessage = null;

        try {
            $encryption = $this->mailEncryption === 'none' || empty($this->mailEncryption) ? null : $this->mailEncryption;
            config([
                'mail.default' => $this->mailMailer ?: 'smtp',
                'mail.mailers.smtp.transport' => 'smtp',
                'mail.mailers.smtp.host' => $host,
                'mail.mailers.smtp.port' => (int) $this->mailPort,
                'mail.mailers.smtp.encryption' => $encryption,
                'mail.mailers.smtp.username' => trim($this->mailUsername),
                'mail.mailers.smtp.password' => $effectivePassword,
                'mail.from.address' => trim($this->mailFromAddress) ?: config('mail.from.address', 'noreply@soillab.gov.in'),
                'mail.from.name' => trim($this->mailFromName) ?: ($this->appName ?: 'Soil Testing Laboratory'),
            ]);

            \Illuminate\Support\Facades\Mail::raw(
                "This is a test email sent from {$this->appName} to verify your SMTP mail configuration.\n\nDate: " . now()->toDayDateTimeString(),
                function ($message) {
                    $fromAddress = trim($this->mailFromAddress) ?: config('mail.from.address', 'noreply@soillab.gov.in');
                    $fromName = trim($this->mailFromName) ?: ($this->appName ?: 'Soil Testing Laboratory');
                    $message->to($this->testEmailRecipient)
                        ->subject("SMTP Test Message - {$fromName}");
                }
            );

            $this->testEmailStatus = 'success';
            $this->testEmailMessage = "Test email dispatched successfully to {$this->testEmailRecipient}.";
        } catch (\Throwable $e) {
            Log::warning('SMTP test email failed: ' . $e->getMessage());
            $this->testEmailStatus = 'error';
            $this->testEmailMessage = 'Failed to send test email. Please check your SMTP configuration and server logs.';
        }
    }

    public function render()
    {
        return view('livewire.admin.settings');
    }
}
