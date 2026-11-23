<?php

declare(strict_types=1);

namespace App\Support;

/** Shared semantic colors for read-only workflow status indicators. */
final class StatusColor
{
    public static function filament(mixed $status): string
    {
        return match (self::normalize($status)) {
            'pending', 'pending review', 'partial', 'under review', 'queued', 'awaiting resident', 'awaiting review', 'ready for pickup', 'review required', 'needs review', 'needs landlord review', 'nakabinbin', 'sinusuri', 'nakapila', 'naghihintay sa residente', 'handa nang kunin', 'kailangan ng pagsusuri' => 'warning',
            'processing', 'in progress', 'new', 'accepted', 'dispatched', 'received', 'pinoproseso', 'isinasagawa', 'bago', 'ipinasa sa device' => 'info',
            'active', 'approved', 'paid', 'completed', 'published', 'resolved', 'sent', 'delivered', 'collected', 'recorded', 'confirmed', 'issued', 'resident', 'aktibo', 'naaprubahan', 'bayad', 'natapos', 'nailathala', 'nalutas', 'naipadala', 'naihatid', 'nakuha na', 'naitala', 'nakumpirma' => 'success',
            'rejected', 'failed', 'overdue', 'delinquent', 'suspended', 'revoked', 'urgent', 'tinanggihan', 'nabigo', 'lampas sa takdang petsa', 'may matagal nang atraso', 'suspendido', 'binawi' => 'danger',
            'inactive', 'closed', 'cancelled', 'canceled', 'archived', 'expired', 'unpublished', 'skipped', 'unknown', 'dismissed', 'awaiting preparation', 'not linked', 'hindi aktibo', 'isinara', 'kinansela', 'ibinasura', 'nag-expire', 'hindi nailathala', 'naghihintay ng paghahanda' => 'gray',
            'planned' => 'warning',
            default => 'gray',
        };
    }

    public static function cssClass(mixed $status): string
    {
        return match (self::filament($status)) {
            'success' => 'hoa-status-chip--success',
            'warning' => 'hoa-status-chip--warning',
            'info' => 'hoa-status-chip--info',
            'danger' => 'hoa-status-chip--danger',
            default => 'hoa-status-chip--neutral',
        };
    }

    public static function priorityFilament(mixed $priority): string
    {
        return match (self::normalize($priority)) {
            'low' => 'gray',
            'medium' => 'info',
            'high' => 'warning',
            'urgent' => 'danger',
            default => 'gray',
        };
    }

    public static function priorityCssClass(mixed $priority): string
    {
        return match (self::priorityFilament($priority)) {
            'info' => 'hoa-status-chip--info',
            'warning' => 'hoa-status-chip--warning',
            'danger' => 'hoa-status-chip--danger',
            default => 'hoa-status-chip--neutral',
        };
    }

    public static function categoryFilament(mixed $category): string
    {
        return 'gray';
    }

    private static function normalize(mixed $status): string
    {
        if ($status instanceof \BackedEnum) {
            $status = $status->value;
        }

        return mb_strtolower(trim((string) $status));
    }
}
