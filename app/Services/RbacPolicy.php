<?php

namespace App\Services;

use App\Enums\UserRole;

/**
 * Matriks Hak Akses (RBAC) resmi SynchTech Solution Accounting.
 * Mode Audit Total sekarang melekat khusus pada akun dengan role DEVELOPER;
 * seluruh role operasional lainnya (TEKNISI, ADMIN_KASIR, SPV, MANAGER, OWNER)
 * berjalan ketat sesuai wewenang aslinya.
 */
class RbacPolicy
{
    /**
     * @return list<UserRole>
     */
    private static function spvUp(): array
    {
        return [UserRole::SPV, UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER];
    }

    /**
     * @return list<UserRole>
     */
    private static function managerUp(): array
    {
        return [UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER];
    }

    /**
     * @return list<UserRole>
     */
    private static function ownerUp(): array
    {
        return [UserRole::OWNER, UserRole::DEVELOPER];
    }

    /**
     * @return list<UserRole>
     */
    private static function kasirUp(): array
    {
        return [UserRole::ADMIN_KASIR, UserRole::SPV, UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER];
    }

    /**
     * @return list<UserRole>
     */
    private static function teknisiOrSpvUp(): array
    {
        return [UserRole::TEKNISI, UserRole::SPV, UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER];
    }

    public static function canViewHpp(UserRole $role): bool
    {
        return in_array($role, self::kasirUp(), true);
    }

    public static function canViewGrossMargin(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canViewNetProfit(UserRole $role): bool
    {
        return in_array($role, self::ownerUp(), true);
    }

    public static function canCreateInvoice(UserRole $role): bool
    {
        return in_array($role, self::kasirUp(), true);
    }

    public static function canManageMasterTaxonomy(UserRole $role): bool
    {
        return in_array($role, self::spvUp(), true);
    }

    public static function canApprovePartRequest(UserRole $role): bool
    {
        return in_array($role, self::kasirUp(), true);
    }

    public static function canVoidDocument(UserRole $role): bool
    {
        return in_array($role, self::spvUp(), true);
    }

    public static function canViewAuditLog(UserRole $role): bool
    {
        return in_array($role, self::spvUp(), true);
    }

    public static function canApproveStockOpname(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canManageRecurringExpenses(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canManageUsers(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canManageCoa(UserRole $role): bool
    {
        return in_array($role, self::ownerUp(), true);
    }

    public static function canManageCoaOrUsers(UserRole $role): bool
    {
        return self::canManageCoa($role);
    }

    public static function canClaimTicket(UserRole $role): bool
    {
        return in_array($role, self::teknisiOrSpvUp(), true);
    }

    public static function canUnreservePart(UserRole $role): bool
    {
        return in_array($role, self::teknisiOrSpvUp(), true);
    }

    public static function canAuditSwitch(UserRole $role): bool
    {
        return $role === UserRole::DEVELOPER;
    }

    public static function canViewBankBalances(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canTransferCashBank(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }

    public static function canAccessSettings(UserRole $role): bool
    {
        return in_array($role, self::kasirUp(), true);
    }

    public static function canManageCompanySettings(UserRole $role): bool
    {
        return in_array($role, self::managerUp(), true);
    }
}
