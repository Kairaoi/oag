<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may see criminal records: the Criminal Division sees every case, a
 * lawyer only the cases allocated to them, and nobody else any.
 */
class CrimeAccess
{
    private const ROLES = ['dpp', 'ag', 'registrar', 'super_admin'];

    /** The Division's own duties; a deputy may hold one without the role. */
    private const DUTIES = [
        'Create:Case', 'Allocate:Case', 'Reallocate:Case', 'Review:Case', 'Reject:Case', 'Close:Case', 'Delete:Case',
        'DecideAgReview:Case', 'FileCourtCase:Case', 'RecordClosure:Case', 'ReturnMagistratesReferral:Case',
        'RecordCourtCaseClosure:Case', 'RecordCourtNotice:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case',
    ];

    public static function seesAll(User $user): bool
    {
        return $user->hasAnyRole(self::ROLES) || $user->canAny(self::DUTIES);
    }

    /** A lawyer without any of the Division's duties. */
    public static function ownOnly(User $user): bool
    {
        return $user->hasRole('user') && ! self::seesAll($user);
    }

    public static function allowed(User $user): bool
    {
        return $user->hasRole('user') || self::seesAll($user);
    }

    /**
     * Limits a list to what the signed-in user may see. $caseColumn holds the
     * case id. Without a signed-in user (scheduled jobs) nothing is limited.
     */
    public static function limit($query, string $caseColumn)
    {
        $user = auth()->user();
        if (! $user || self::seesAll($user)) {
            return $query;
        }

        return $query->whereIn($caseColumn, fn ($own) => $own->select('own_cases.id')->from('cases as own_cases')
            ->where('own_cases.lawyer_id', $user->hasRole('user') ? $user->id : 0));
    }
}
