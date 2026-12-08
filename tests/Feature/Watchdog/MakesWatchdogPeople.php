<?php

namespace Tests\Feature\Watchdog;

use App\Models\Authentication;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;

/** Members, the Board and swipes for the watchdog tests. */
trait MakesWatchdogPeople
{
    /** An active member, with a role holding the given permissions ([object, operation] pairs). */
    private function member(array $permissions = [], string $roleName = ''): User
    {
        $this->claimSuperuserRole();
        $user = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $user->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);

        if ($permissions) {
            $role = Role::query()->firstOrCreate(['name' => $roleName ?: 'role-'.$user->id], ['description' => '']);
            foreach ($permissions as [$object, $operation]) {
                RolePermission::query()->firstOrCreate(['role_id' => $role->id, 'object' => $object, 'operation' => $operation]);
            }
            UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
        }

        return $user;
    }

    /** A Board member: the BoD role with the Board's report and watchdog permissions. */
    private function boardMember(): User
    {
        return $this->member([['reports', 'manage'], ['reports', 'all'], ['reports', 'users'], ['watchdog', 'view']], 'BoD');
    }

    /** A superuser who isn't on the Board. */
    private function superuser(): User
    {
        $user = $this->member([['reports', 'manage']]);
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => 1]);

        return $user;
    }

    /** Role id 1 is the superuser role; claim it so no role made here gets it by accident. */
    private function claimSuperuserRole(): void
    {
        if (Role::query()->find(1) === null) {
            $role = new Role(['name' => 'Superusers', 'description' => '']);
            $role->id = 1;
            $role->save();
        }
    }

    private function tool(string $name): Gatekeeper
    {
        return Gatekeeper::factory()->create(['name' => $name, 'type' => 'lockout']);
    }

    private function swipe(User $user, Gatekeeper $gatekeeper, string $at): Authentication
    {
        return Authentication::query()->forceCreate([
            'gatekeeper_id' => $gatekeeper->id, 'rfid' => 'fob-'.$user->id, 'result' => 'allow',
            'user_id' => $user->id, 'lock_in' => $at, 'lock_out' => $at,
        ]);
    }
}
