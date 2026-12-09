<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\Mfa;
use App\Support\SecuritySettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class ManageSecurity extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Security settings';

    protected static ?string $slug = 'security';

    protected static string $view = 'filament.pages.manage-security';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    public function getSubheading(): string
    {
        return 'The sign-in rules for everyone. The AG and the DPP get a message when these change.';
    }

    public function mount(): void
    {
        $this->form->fill(['setup_code' => SecuritySettings::setupCode(), 'new_password' => SecuritySettings::newPasswordFirst(), 'password_minutes' => SecuritySettings::passwordMinutes()]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Section::make('Connecting a phone (MFA)')->schema([
                Toggle::make('setup_code')
                    ->label('Ask for a setup code from the administrator')
                    ->live()
                    ->helperText(fn (Get $get) => $get('setup_code')
                        ? 'Safest. You give each person a code, and they type it once when they connect their phone.'
                        : 'Not safe: anyone who knows a person\'s password can connect their own phone to that account first.'),
            ]),
            Section::make('Passwords')->schema([
                Toggle::make('new_password')
                    ->label('Ask for a new password at the first sign-in')
                    ->live()
                    ->helperText(fn (Get $get) => $get('new_password')
                        ? 'Safest. When you give someone a password, for a new account or a forgotten one, they must replace it with their own before they can do anything.'
                        : 'Not safe: people may keep the password you gave them, so you, and anyone who saw it, know it.'),
                Select::make('password_minutes')
                    ->label('Passwords run out')
                    ->options(fn () => self::periods())
                    ->in(fn () => array_keys(self::periods()))
                    ->required()
                    ->selectablePlaceholder(false)
                    ->native()
                    ->helperText('People are warned on their Home page first, and choose a new password when they sign in.'),
            ]),
        ]);
    }

    /** The usual choices, and a test value already in use. */
    private static function periods(): array
    {
        return SecuritySettings::PERIODS + [SecuritySettings::passwordMinutes() => SecuritySettings::periodLabel(SecuritySettings::passwordMinutes())];
    }

    public function saveAction(): Action
    {
        $offCode = fn () => SecuritySettings::setupCode() && ! ($this->data['setup_code'] ?? false);
        $offPassword = fn () => SecuritySettings::newPasswordFirst() && ! ($this->data['new_password'] ?? false);
        $turningOff = fn () => $offCode() || $offPassword();

        return Action::make('save')
            ->label('Save')
            ->authorize(fn () => self::canAccess())
            ->requiresConfirmation($turningOff)
            ->modalHidden(fn () => ! $turningOff())
            ->modalHeading(fn () => $offCode() && $offPassword() ? 'Turn off these two safety checks?' : ($offCode() ? 'Turn off the setup code?' : 'Stop asking for a new password?'))
            ->modalDescription(fn () => implode(' ', array_filter([
                $offCode() ? 'Anyone who knows a person\'s password will be able to connect their own phone to that account before the person does.' : null,
                $offPassword() ? 'People may keep the password you gave them, so you, and anyone who saw it, will know it.' : null,
            ])))
            ->modalSubmitActionLabel('Turn it off')
            ->color(fn () => $turningOff() ? 'danger' : 'primary')
            ->action(function () {
                $wasOn = SecuritySettings::setupCode();
                $data = $this->form->getState();
                SecuritySettings::save((bool) $data['setup_code'], (int) $data['password_minutes'], (bool) $data['new_password']);
                Notification::make()->success()->title('Saved')->send();

                $waiting = Mfa::whereState(User::query(), Mfa::WAITING)->count();
                if (! $wasOn && $data['setup_code'] && $waiting) {
                    Notification::make()->warning()->persistent()->title("$waiting waiting for setup need a setup code")
                        ->body('On the Users page, open the "Waiting for setup" tab, tick them all and choose "Turn on MFA and print slips".')->send();
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')
                ->icon('heroicon-m-clock')->color('gray')
                ->modalHeading('Changes to the security settings')
                ->modalContent(fn () => view('filament.permission-history', ['changes' => SecuritySettings::history()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
        ];
    }
}
