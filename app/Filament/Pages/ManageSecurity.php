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
        $this->form->fill(['setup_code' => SecuritySettings::setupCode(), 'password_minutes' => SecuritySettings::passwordMinutes()]);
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
        $turningOff = fn () => SecuritySettings::setupCode() && ! ($this->data['setup_code'] ?? false);

        return Action::make('save')
            ->label('Save')
            ->authorize(fn () => self::canAccess())
            ->requiresConfirmation($turningOff)
            ->modalHidden(fn () => ! $turningOff())
            ->modalHeading('Turn off the setup code?')
            ->modalDescription('Anyone who knows a person\'s password will be able to connect their own phone to that account before the person does.')
            ->modalSubmitActionLabel('Turn it off')
            ->color(fn () => $turningOff() ? 'danger' : 'primary')
            ->action(function () {
                $wasOn = SecuritySettings::setupCode();
                $data = $this->form->getState();
                SecuritySettings::save((bool) $data['setup_code'], (int) $data['password_minutes']);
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
