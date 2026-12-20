<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\Role;
use App\Models\User;
use App\Models\UserAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesMembers;

final class ApiTokenGenerationTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function a_user_can_have_tokens_generated()
    {
        $this->signIn();

        $this->assertCount(0, auth()->user()->tokens);

        auth()->user()->createToken('test');

        $this->assertCount(1, auth()->user()->refresh()->tokens);
    }

    #[Test]
    public function developer_page_renders_the_inertia_page_with_tokens(): void
    {
        $user = $this->apiDeveloper();
        $user->createToken('existing');

        $this->actingAs($user)
            ->get(route('developer'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('developer/index')
                ->has('tokens', 1)
                ->where('tokens.0.name', 'existing'));
    }

    #[Test]
    public function a_basic_developer_is_not_offered_advanced_scopes(): void
    {
        $user = $this->apiDeveloper(Role::OFFICER);

        $this->actingAs($user)
            ->get(route('developer'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('developer/index')
                ->where('availableScopes', fn ($scopes) => collect($scopes)->pluck('value')->all() === [
                    'clan:read', 'division:read',
                ]));
    }

    #[Test]
    public function a_senior_leader_token_manager_is_not_offered_advanced_scopes_by_default(): void
    {
        $this->actingAs($this->apiDeveloper(Role::SENIOR_LEADER))
            ->get(route('developer'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('availableScopes', fn ($scopes) => collect($scopes)->pluck('value')->all() === ['clan:read', 'division:read']));
    }

    #[Test]
    public function a_token_manager_granted_advanced_scopes_is_offered_them(): void
    {
        $user = $this->apiDeveloper(Role::SENIOR_LEADER, advanced: true);

        $this->actingAs($user)
            ->get(route('developer'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('developer/index')
                ->where('availableScopes', fn ($scopes) => collect($scopes)->pluck('value')->all() === [
                    'clan:read', 'division:read', 'division:read-advanced', 'division:write', 'discord:timeout',
                ]));
    }

    #[Test]
    public function a_developer_cannot_generate_a_token_with_a_scope_outside_their_access(): void
    {
        $user = $this->apiDeveloper(Role::OFFICER);

        $this->actingAs($user)
            ->post(route('developer.token.store'), [
                'token_name' => 'test',
                'scopes'     => ['division:write'],
            ])
            ->assertSessionHasErrors('scopes.0');

        $this->assertCount(0, $user->refresh()->tokens);
    }

    #[Test]
    public function a_developer_can_generate_a_token_with_an_allowed_scope(): void
    {
        $user = $this->apiDeveloper(Role::SENIOR_LEADER, advanced: true);

        $this->actingAs($user)
            ->post(route('developer.token.store'), [
                'token_name' => 'test',
                'scopes'     => ['division:read', 'division:read-advanced'],
            ])
            ->assertRedirect(route('developer'));

        $token = $user->refresh()->tokens->first();
        $this->assertSame(['division:read', 'division:read-advanced'], $token->abilities);
    }

    #[Test]
    public function a_developer_can_update_an_existing_tokens_scopes(): void
    {
        $user  = $this->apiDeveloper(Role::SENIOR_LEADER, advanced: true);
        $token = $user->createToken('existing', ['division:read']);

        $this->actingAs($user)
            ->patch(route('developer.token.update'), [
                'token_id' => $token->accessToken->id,
                'scopes'   => ['division:read', 'division:write'],
            ])
            ->assertRedirect(route('developer'));

        $this->assertSame(['division:read', 'division:write'], $token->accessToken->fresh()->abilities);
    }

    #[Test]
    public function a_developer_cannot_update_a_tokens_scopes_beyond_their_own_access(): void
    {
        $user  = $this->apiDeveloper(Role::OFFICER);
        $token = $user->createToken('existing', ['division:read']);

        $this->actingAs($user)
            ->patch(route('developer.token.update'), [
                'token_id' => $token->accessToken->id,
                'scopes'   => ['division:write'],
            ])
            ->assertSessionHasErrors('scopes.0');

        $this->assertSame(['division:read'], $token->accessToken->fresh()->abilities);
    }

    #[Test]
    public function a_developer_cannot_update_another_users_token_scopes(): void
    {
        $owner = $this->apiDeveloper(Role::SENIOR_LEADER, advanced: true);
        $other = $this->apiDeveloper(Role::SENIOR_LEADER, advanced: true);
        $token = $owner->createToken('existing', ['division:read']);

        $this->actingAs($other)
            ->patch(route('developer.token.update'), [
                'token_id' => $token->accessToken->id,
                'scopes'   => ['division:write'],
            ])
            ->assertNotFound();

        $this->assertSame(['division:read'], $token->accessToken->fresh()->abilities);
    }

    #[Test]
    public function a_user_can_have_tokens_revoked()
    {
        $this->signIn();

        auth()->user()->createToken('test');

        $this->assertCount(1, auth()->user()->tokens);

        auth()->user()->tokens()->delete();

        $this->assertCount(0, auth()->user()->refresh()->tokens);
    }

    #[Test]
    public function an_officer_cannot_manage_api_tokens()
    {
        $user  = $this->createOfficer();
        $token = $user->createToken('existing');

        $this->actingAs($user);

        $this->get(route('developer'))->assertForbidden();
        $this->post(route('developer.token.store'), ['token_name' => 'test'])->assertForbidden();
        $this->delete(route('developer.token.delete'), ['token_id' => $token->accessToken->id])->assertForbidden();

        $this->assertCount(1, $user->refresh()->tokens);
    }

    #[Test]
    public function a_member_cannot_manage_api_tokens()
    {
        $this->actingAs($this->createMemberWithUser());

        $this->get(route('developer'))->assertForbidden();
    }

    #[Test]
    public function a_token_name_is_required_when_generating_an_api_token()
    {
        $this->actingAs($this->createAdmin(userAttributes: ['developer' => false]));

        $this->post(route('developer.token.store', []))
            ->assertSessionHasErrors('token_name');
    }

    #[Test]
    public function an_admin_can_create_and_revoke_their_own_token()
    {
        $admin = $this->createAdmin(userAttributes: ['developer' => false]);

        $this->actingAs($admin);

        $this->get(route('developer'))->assertOk();
        $this->post(route('developer.token.store'), ['token_name' => 'test'])->assertRedirect(route('developer'));
        $this->assertCount(1, $admin->refresh()->tokens);

        $this->delete(route('developer.token.delete'), ['token_id' => $admin->tokens->first()->id]);

        $this->assertCount(0, $admin->refresh()->tokens);
    }

    private function apiDeveloper(Role $role = Role::MEMBER, bool $advanced = false): User
    {
        $user = User::factory()->create(['role' => $role]);
        UserAbility::create(['user_id' => $user->id, 'ability' => Ability::ManageApiTokens->value, 'reason' => 'test']);

        if ($advanced) {
            UserAbility::create(['user_id' => $user->id, 'ability' => Ability::UseAdvancedApiScopes->value, 'reason' => 'test']);
        }

        return $user;
    }
}
