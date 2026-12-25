<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Statamic\Auth\File\User as FileUser;
use Statamic\Auth\User as AuthUser;
use Statamic\Auth\UserRepositoryManager;
use Statamic\Contracts\Auth\RoleRepository;
use Statamic\Contracts\Auth\UserGroupRepository;
use Statamic\Contracts\Auth\UserRepository;
use Statamic\Facades\Role;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Events\SsoAssigningRoles;
use UAMSWeb\Aether\Sso\Events\SsoRolesAssigned;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\Roles\DefaultRoleAssigner;
use UAMSWeb\Aether\Sso\Roles\RoleAssigner;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * The roles and groups a user created by sign-in gets (Option A on
 * UAMS-Web/aether-sso#5), against Statamic's file user, role and group
 * repositories in files of this test's own.
 *
 * @command  vendor/bin/pest tests/Integration/RoleAssignmentTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory and role and group files, so parallel workers share nothing
    $this->authDirectory = sys_get_temp_dir().'/aether-sso-roles-'.uniqid('', true);
    File::ensureDirectoryExists($this->authDirectory.'/users');
    config(['statamic.stache.stores.users.directory' => $this->authDirectory.'/users']);
    $store = Stache::store('users');
    if ($store instanceof Store) {
        $store->directory($this->authDirectory.'/users');
    }

    Stache::clear();
    config([
        'statamic.users.repositories.file.paths.roles' => $this->authDirectory.'/roles.yaml',
        'statamic.users.repositories.file.paths.groups' => $this->authDirectory.'/groups.yaml',
    ]);
    app()->forgetInstance(UserRepositoryManager::class);
    app()->forgetInstance(UserRepository::class);
    app()->forgetInstance(RoleRepository::class);
    app()->forgetInstance(UserGroupRepository::class);
    Facade::clearResolvedInstances();

    // Make the roles and groups the tests name: two plain roles, a super role, a plain group and one holding the super role
    roleTestMakeRole('editor', ['access cp']);
    roleTestMakeRole('author', ['access cp']);
    roleTestMakeRole('admin', ['super']);
    roleTestMakeGroup('staff', []);
    roleTestMakeGroup('owners', ['admin']);

    // Create users on sign-in
    config(['aether-sso.allow_registration' => true]);
});

afterEach(function (): void {
    // Remove this test's users, roles and groups
    File::deleteDirectory($this->authDirectory);
});

/**
 * Save a role.
 *
 * @param  string  $handle  The role's handle.
 * @param  list<string>  $permissions  Its permissions.
 */
function roleTestMakeRole(string $handle, array $permissions): void
{
    $role = Role::make($handle);
    $role->title(ucfirst($handle));
    $role->permissions($permissions);
    $role->save();
}

/**
 * Save a group.
 *
 * @param  string  $handle  The group's handle.
 * @param  list<string>  $roles  The role handles it holds.
 */
function roleTestMakeGroup(string $handle, array $roles): void
{
    $group = UserGroup::make();
    $group->handle($handle);
    $group->title(ucfirst($handle));
    $group->roles($roles);
    $group->save();
}

/**
 * The fixture identity.
 *
 * @return Identity The identity.
 */
function roleTestIdentity(): Identity
{
    return new Identity('oid-lee', null, null, 'lee@example.test', 'Lee', 'Roe', 'Lee Roe');
}

/**
 * Sign the fixture identity in, then read its user back from the repository.
 *
 * @return FileUser The signed-in user, read fresh.
 */
function roleTestSignIn(): FileUser
{
    // Sign in
    $id = app(SignInService::class)->signIn(roleTestIdentity())->getAuthIdentifier();

    // Read the user back as stored
    Stache::clear();
    $user = is_string($id) ? User::find($id) : null;
    if (! $user instanceof FileUser) {
        throw new LogicException('The signed-in user was not stored.');
    }

    return $user;
}

/**
 * The role and group handles stored on a user.
 *
 * @param  FileUser  $user  The user.
 * @return array{roles: list<mixed>, groups: list<mixed>} The handles.
 */
function roleTestHandles(FileUser $user): array
{
    // Read the handles as stored, not through the repositories
    $roles = $user->get('roles');
    $groups = $user->get('groups');

    return [
        'roles' => is_array($roles) ? array_values($roles) : [],
        'groups' => is_array($groups) ? array_values($groups) : [],
    ];
}

it('gives a new user exactly the configured roles and groups', function (): void {
    // Name one role and one group, and sign in
    config(['aether-sso.default_roles' => ['editor'], 'aether-sso.default_groups' => ['staff']]);

    // Expect those and nothing else, stored on the user
    expect(roleTestHandles(roleTestSignIn()))->toBe(['roles' => ['editor'], 'groups' => ['staff']]);
});

it('gives a new user no role, no group and no Control Panel access when none is configured', function (): void {
    // Sign in with the defaults
    $user = roleTestSignIn();

    // Expect nothing assigned
    expect(roleTestHandles($user))->toBe(['roles' => [], 'groups' => []])
        ->and($user->hasPermission('access cp'))->toBeFalse();
});

it("leaves an existing user's roles and groups, including one granted by hand, unchanged", function (): void {
    // Save a linked user an editor gave the author role, and configure other defaults
    $existing = User::make();
    if (! $existing instanceof AuthUser) {
        throw new LogicException('The user repository made a user that is not a Statamic user.');
    }

    $existing->email('lee@example.test');
    $existing->set(UserMatcher::OBJECT_ID_KEY, 'oid-lee');
    $existing->assignRole('author');
    $existing->save();
    config(['aether-sso.default_roles' => ['editor'], 'aether-sso.default_groups' => ['staff']]);

    // Expect the sign-in to change nothing
    expect(roleTestHandles(roleTestSignIn()))->toBe(['roles' => ['author'], 'groups' => []]);
});

it('logs a role or group that does not exist and still signs the person in', function (): void {
    // Name a missing role and group beside real ones, and sign in
    $log = Log::spy();
    config(['aether-sso.default_roles' => ['ghost', 'editor'], 'aether-sso.default_groups' => ['phantom', 'staff']]);
    $user = roleTestSignIn();

    // Expect the real ones assigned and one error per missing handle
    expect(roleTestHandles($user))->toBe(['roles' => ['editor'], 'groups' => ['staff']]);
    $log->shouldHaveReceived('error', ['Aether SSO: did not assign a role to a new user, because no role has that handle.', ['role' => 'ghost']])->once();
    $log->shouldHaveReceived('error', ['Aether SSO: did not add a new user to a group, because no group has that handle.', ['group' => 'phantom']])->once();
});

it('never grants super access, whether by a role, a group or the handle super', function (): void {
    // Name the super role, a group holding it and the bare handle, and sign in
    $log = Log::spy();
    config(['aether-sso.default_roles' => ['admin', 'super'], 'aether-sso.default_groups' => ['owners']]);
    $user = roleTestSignIn();

    // Expect nothing assigned, no super access, and each refusal logged
    expect(roleTestHandles($user))->toBe(['roles' => [], 'groups' => []])
        ->and($user->isSuper())->toBeFalse();
    $log->shouldHaveReceived('error', ['Aether SSO: did not assign a role to a new user, because it grants super access.', ['role' => 'admin']])->once();
    $log->shouldHaveReceived('error', ['Aether SSO: did not assign a role to a new user, because no role has that handle.', ['role' => 'super']])->once();
    $log->shouldHaveReceived('error', ['Aether SSO: did not add a new user to a group, because it grants super access.', ['group' => 'owners']])->once();
});

it('ignores a configured handle that is not a string', function (): void {
    // Name a role beside a value that is not a handle, and record what listeners are offered
    config(['aether-sso.default_roles' => [42, 'editor'], 'aether-sso.default_groups' => [7, 'staff']]);
    $offered = [];
    Event::listen(SsoAssigningRoles::class, static function (SsoAssigningRoles $event) use (&$offered): void {
        $offered = ['roles' => $event->assignment->roles, 'groups' => $event->assignment->groups];
    });

    // Expect listeners offered the handles alone, as lists, and those assigned
    expect(roleTestHandles(roleTestSignIn()))->toBe(['roles' => ['editor'], 'groups' => ['staff']])
        ->and($offered)->toBe(['roles' => ['editor'], 'groups' => ['staff']]);
});

it('lets a listener change the roles and groups, but not grant super access', function (): void {
    // Replace the configured result with the author role, the super role and the staff group
    config(['aether-sso.default_roles' => ['editor']]);
    Event::listen(SsoAssigningRoles::class, static function (SsoAssigningRoles $event): void {
        $event->assignment->roles = ['author', 'admin'];
        $event->assignment->groups = ['staff'];
    });

    // Expect the listener's result, without the super role
    expect(roleTestHandles(roleTestSignIn()))->toBe(['roles' => ['author'], 'groups' => ['staff']]);
});

it('announces the roles and groups it assigned', function (): void {
    // Configure a real and a missing role and a group, and sign in
    Event::fake([SsoRolesAssigned::class]);
    config(['aether-sso.default_roles' => ['editor', 'ghost'], 'aether-sso.default_groups' => ['staff']]);
    roleTestSignIn();

    // Expect the event to carry only what was assigned, with the identity
    Event::assertDispatched(SsoRolesAssigned::class, static fn (SsoRolesAssigned $event): bool => $event->roles === ['editor']
        && $event->groups === ['staff']
        && $event->identity->objectId === 'oid-lee'
        && $event->user->email() === 'lee@example.test');
});

it('binds the default assigner', function (): void {
    // Expect the container to resolve the Option A assigner
    expect(app(RoleAssigner::class))->toBeInstanceOf(DefaultRoleAssigner::class);
});

it('calls a replacement assigner for a new user only, with no change to the sign-in service', function (): void {
    // Bind an assigner that records its calls and gives the author role
    $assigner = new class implements RoleAssigner
    {
        /**
         * The object identifiers it was called for.
         *
         * @var list<string>
         */
        public array $calls = [];

        /**
         * Record the call and give the author role.
         *
         * @param  AuthUser  $user  The new user.
         * @param  Identity  $identity  The identity.
         */
        public function assign(AuthUser $user, Identity $identity): void
        {
            $this->calls[] = $identity->objectId;
            $user->assignRole('author');
        }
    };
    app()->instance(RoleAssigner::class, $assigner);

    // Sign in twice
    $first = roleTestSignIn();
    roleTestSignIn();

    // Expect one call, for the new user, and its role stored
    expect($assigner->calls)->toBe(['oid-lee'])
        ->and(roleTestHandles($first)['roles'])->toBe(['author']);
});
