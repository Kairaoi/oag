<?php

namespace App\Notifications;

/** The same message and history as for permissions, kept apart by its own type. */
class SecuritySettingsChanged extends PermissionsChanged
{
    protected string $title = 'Security settings changed';
}
