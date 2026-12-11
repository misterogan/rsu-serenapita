<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected User $super;
    protected User $admin;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $superRole = Role::where('name', Role::SUPER_ADMIN)->firstOrFail();
        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['permissions' => []]);
        $staffRole = Role::create(['name' => 'Staf uji', 'permissions' => ['dashboard', 'news']]);

        $this->super = $this->makeUser('super@test.id', $superRole);
        $this->admin = $this->makeUser('admin@test.id', $adminRole);
        $this->staff = $this->makeUser('staf@test.id', $staffRole);
    }

    protected function makeUser(string $email, Role $role): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => 'lama-12345', 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
    }

    public function test_super_admin_resets_user_password(): void
    {
        $this->actingAs($this->super)->get('/admin')->assertRedirect(route('admin.password-reset'));
        $this->actingAs($this->super)->get(route('admin.password-reset', ['q' => 'staf']))->assertOk()->assertSee('staf@test.id')->assertSee('Reset Password User');

        $this->actingAs($this->super)
            ->post(route('admin.password-reset.update', $this->staff), ['password' => 'baru-12345', 'password_confirmation' => 'baru-12345'])
            ->assertRedirect()->assertSessionHas('ok');

        $this->assertTrue(Hash::check('baru-12345', $this->staff->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->super->id]);
        $this->assertStringContainsString('#'.$this->staff->id, ActivityLog::latest('id')->first()->action);
    }

    public function test_validation_requires_min_8_and_confirmation(): void
    {
        $this->actingAs($this->super)->post(route('admin.password-reset.update', $this->staff), ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrors('password', null, 'reset'.$this->staff->id);
        $this->actingAs($this->super)->post(route('admin.password-reset.update', $this->staff), ['password' => 'baru-12345', 'password_confirmation' => 'beda-12345'])
            ->assertSessionHasErrors('password', null, 'reset'.$this->staff->id);
        $this->assertTrue(Hash::check('lama-12345', $this->staff->fresh()->password));
    }

    public function test_reset_clears_sessions_and_remember_token(): void
    {
        $this->staff->forceFill(['remember_token' => 'token-lama'])->save();
        DB::table('sessions')->insert(['id' => 'sess-staf', 'user_id' => $this->staff->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 'sess-admin', 'user_id' => $this->admin->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->super)->post(route('admin.password-reset.update', $this->staff), ['password' => 'baru-12345', 'password_confirmation' => 'baru-12345']);

        $this->assertNull($this->staff->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-staf']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-admin']);
    }

    public function test_super_admin_blocked_from_other_admin_routes(): void
    {
        foreach (['/admin/dashboard', '/admin/users', '/admin/roles', '/admin/news', '/admin/logs', '/admin/help', '/admin/management', '/admin/users/'.$this->staff->id.'/edit'] as $url) {
            $this->actingAs($this->super)->get($url)->assertForbidden();
        }
        $this->actingAs($this->super)->put('/admin/users/'.$this->staff->id, ['name' => 'x', 'email' => 'x@x.id', 'role_id' => $this->super->role_id])->assertForbidden();
        $this->actingAs($this->super)->put(route('admin.roles.update'), ['perm' => []])->assertForbidden();
        $this->assertSame($this->staff->role_id, $this->staff->fresh()->role_id);
    }

    public function test_admin_blocked_from_reset_page(): void
    {
        $this->actingAs($this->admin)->get(route('admin.password-reset'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.password-reset.update', $this->staff), ['password' => 'baru-12345', 'password_confirmation' => 'baru-12345'])->assertForbidden();
        $this->actingAs($this->staff)->get(route('admin.password-reset'))->assertForbidden();
        $this->assertTrue(Hash::check('lama-12345', $this->staff->fresh()->password));
    }

    public function test_cannot_reset_self_or_other_super_admin(): void
    {
        $other = $this->makeUser('super2@test.id', $this->super->role);
        $payload = ['password' => 'baru-12345', 'password_confirmation' => 'baru-12345'];

        $this->actingAs($this->super)->post(route('admin.password-reset.update', $other), $payload)->assertForbidden();
        $this->actingAs($this->super)->post(route('admin.password-reset.update', $this->super), $payload)->assertForbidden();
        $this->assertTrue(Hash::check('lama-12345', $other->fresh()->password));
        $this->assertTrue(Hash::check('lama-12345', $this->super->fresh()->password));
    }

    public function test_super_admin_hidden_from_users_and_roles_for_admin(): void
    {
        $this->actingAs($this->admin)->get('/admin/users')->assertOk()->assertDontSee('super@test.id');
        $this->actingAs($this->admin)->get('/admin/users/'.$this->super->id.'/edit')->assertNotFound();
    }

    public function test_artisan_command_creates_super_admin(): void
    {
        $this->artisan('user:make-super-admin', ['email' => 'baru@test.id'])
            ->expectsQuestion('Nama', 'Super Baru')
            ->expectsQuestion('Kata sandi (min. 8 karakter)', 'rahasia-123')
            ->expectsQuestion('Ulangi kata sandi', 'rahasia-123')
            ->assertSuccessful();

        $u = User::where('email', 'baru@test.id')->first();
        $this->assertTrue($u->isSuperAdmin());
        $this->assertTrue(Hash::check('rahasia-123', $u->password));
    }
}
