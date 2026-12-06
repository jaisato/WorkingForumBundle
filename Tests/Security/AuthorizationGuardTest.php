<?php

namespace Yosimitso\WorkingForumBundle\Tests\Security;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Yosimitso\WorkingForumBundle\Entity\Forum;
use Yosimitso\WorkingForumBundle\Entity\Subforum;
use Yosimitso\WorkingForumBundle\Entity\User;
use Yosimitso\WorkingForumBundle\Security\AuthorizationGuard;

/**
 * Who may read a subforum: the anonymous-read setting, bans and the
 * subforum's allowed roles.
 *
 * The guard reads the token the way the application's firewall leaves it: a
 * security user (Symfony's UserInterface, with the roles) whose user() method
 * returns the forum's user (with the ban). These tests used to hand it an
 * object that was not a token at all, which PHPUnit refuses to return from
 * getToken(): every one of them stopped on that warning before asserting
 * anything, and the directory was not in the suite either.
 */
class AuthorizationGuardTest extends TestCase
{
    private function getTestedClass(TokenStorageInterface $tokenStorage, bool $allowAnonymousToRead): AuthorizationGuard
    {
        return new AuthorizationGuard(
            $this->createMock(AuthorizationCheckerInterface::class),
            $tokenStorage,
            $allowAnonymousToRead
        );
    }

    private function getMockPublicSubforum(): Subforum
    {
        $forum = (new Forum())
                ->setName('forumName');
        return (new Subforum())
                ->setName('subforumName')
                ->setForum($forum)
            ;
    }

    private function getMockRestrictedSubforum(array $allowedRoles = ['ROLE_MODERATOR', 'ROLE_ADMIN', 'ROLE_SUPERADMIN']): Subforum
    {
        return $this->getMockPublicSubforum()->setAllowedRoles($allowedRoles);
    }

    /**
     * A logged-in user with these roles.
     *
     * @param list<string> $roles
     */
    private function getMockUser(array $roles, bool $banned = false): TokenStorageInterface
    {
        $forumUser = $this->getMockBuilder(User::class)
            ->onlyMethods(['isBanned'])
            ->getMockForAbstractClass();
        $forumUser->method('isBanned')->willReturn($banned);

        // getPassword(), getSalt() and getUsername() are what UserInterface
        // asked for before Symfony 6; they cost nothing on the versions that
        // dropped them.
        $securityUser = new class($roles, $forumUser) implements UserInterface
        {
            private $roles;
            private $forumUser;

            public function __construct(array $roles, $forumUser)
            {
                $this->roles = $roles;
                $this->forumUser = $forumUser;
            }

            public function getRoles(): array
            {
                return $this->roles;
            }

            public function getPassword(): ?string
            {
                return null;
            }

            public function getSalt(): ?string
            {
                return null;
            }

            public function eraseCredentials(): void
            {
            }

            public function getUsername(): string
            {
                return 'user';
            }

            public function getUserIdentifier(): string
            {
                return 'user';
            }

            public function user()
            {
                return $this->forumUser;
            }
        };

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($securityUser);

        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        return $tokenStorage;
    }

    private function getMockClassicUser(bool $banned = false): TokenStorageInterface
    {
        return $this->getMockUser(['ROLE_USER'], $banned);
    }

    private function getMockAdminUser(): TokenStorageInterface
    {
        return $this->getMockUser(['ROLE_ADMIN']);
    }

    /**
     * Nobody logged in: the firewall leaves no token.
     */
    private function getMockAnonymousUser(): TokenStorageInterface
    {
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn(null);

        return $tokenStorage;
    }

    public function testAnonymousUserAllowed()
    {
        $user = $this->getMockAnonymousUser();
        $testedClass = $this->getTestedClass($user, true);
        $this->assertTrue($testedClass->hasSubforumAccess($this->getMockPublicSubforum())); // ACCORDING TO SETTINGS, ANONYMOUS USERS SHOULD BE ALLOWED TO READ
    }

    public function testAnonymousUserForbidden()
    {
        $user = $this->getMockAnonymousUser();
        $testedClass = $this->getTestedClass($user, false);
        $this->assertFalse($testedClass->hasSubforumAccess($this->getMockPublicSubforum())); // ACCORDING TO SETTINGS, ANONYMOUS USERS SHOULDN'T BE ALLOWED TO READ
        $this->assertSame('message.error.must_be_logged', $testedClass->getErrorMessage());

        $user = $this->getMockClassicUser();
        $testedClass = $this->getTestedClass($user, false);
        $this->assertTrue($testedClass->hasSubforumAccess($this->getMockPublicSubforum())); // A REGISTERED USER SHOULD BE ALLOWED TO READ
    }

    public function testBannedUser()
    {
        $user = $this->getMockClassicUser(true); // BANNED
        $testedClass = $this->getTestedClass($user, false);
        $this->assertFalse($testedClass->hasSubforumAccess($this->getMockPublicSubforum()));
        $this->assertSame('message.error.banned', $testedClass->getErrorMessage());
    }

    public function testRestrictedSubforum()
    {
        $user = $this->getMockAnonymousUser(); // ANONYMOUS
        $testedClass = $this->getTestedClass($user, false);
        $this->assertFalse($testedClass->hasSubforumAccess($this->getMockRestrictedSubforum()));

        $user = $this->getMockClassicUser(false); // CLASSIC USER
        $testedClass = $this->getTestedClass($user, false);
        $this->assertFalse($testedClass->hasSubforumAccess($this->getMockRestrictedSubforum()));
        $this->assertSame('message.error.restricted_access', $testedClass->getErrorMessage());

        $user = $this->getMockClassicUser(true); // BANNED USER
        $testedClass = $this->getTestedClass($user, false);
        $this->assertFalse($testedClass->hasSubforumAccess($this->getMockRestrictedSubforum()));

        $admin = $this->getMockAdminUser(); // ADMIN
        $testedClass = $this->getTestedClass($admin, false);
        $this->assertTrue($testedClass->hasSubforumAccess($this->getMockRestrictedSubforum()));
    }

    /**
     * Anonymous reading opens the forum, not the subforums kept for members:
     * a visitor who is not logged in has no role, ROLE_USER included. The
     * fallback for users without roles used to give them ROLE_USER, so a
     * subforum allowed to ROLE_USER was readable by anyone once anonymous
     * reading was on.
     */
    public function testAMembersOnlySubforumIsClosedToAnonymousReaders()
    {
        $membersOnly = $this->getMockRestrictedSubforum(['ROLE_USER']);

        $testedClass = $this->getTestedClass($this->getMockAnonymousUser(), true);
        $this->assertFalse($testedClass->hasSubforumAccess($membersOnly));
        $this->assertSame('message.error.restricted_access', $testedClass->getErrorMessage());
        $this->assertSame([], $testedClass->hasSubforumAccessList([$membersOnly]));

        $testedClass = $this->getTestedClass($this->getMockClassicUser(), true);
        $this->assertTrue($testedClass->hasSubforumAccess($membersOnly));

        // A logged-in user whose provider returns no role still falls back to ROLE_USER.
        $testedClass = $this->getTestedClass($this->getMockUser([]), true);
        $this->assertTrue($testedClass->hasSubforumAccess($membersOnly));
    }

    /**
     * A blank first entry - what " , ROLE_ADMIN" in the admin form stored - is
     * not "no roles": only the first entry used to be read, so the subforum
     * was open to everyone.
     *
     * @dataProvider rolesWithBlankEntries
     */
    public function testARoleAfterABlankEntryStillRestrictsTheSubforum(array $allowedRoles)
    {
        $subforum = $this->getMockRestrictedSubforum($allowedRoles);

        $this->assertTrue($subforum->hasAllowedRoles());

        $testedClass = $this->getTestedClass($this->getMockClassicUser(), true);
        $this->assertFalse($testedClass->hasSubforumAccess($subforum));
        $this->assertSame('message.error.restricted_access', $testedClass->getErrorMessage());

        $this->assertFalse($this->getTestedClass($this->getMockAnonymousUser(), true)->hasSubforumAccess($subforum));
        $this->assertTrue($this->getTestedClass($this->getMockAdminUser(), true)->hasSubforumAccess($subforum));
    }

    public function rolesWithBlankEntries(): array
    {
        return [
            'blank first' => [['', 'ROLE_ADMIN']],
            'spaces first' => [['  ', 'ROLE_ADMIN']],
            'several blanks first' => [['', '', 'ROLE_MODERATOR', 'ROLE_ADMIN']],
        ];
    }

    /**
     * @dataProvider noRoles
     */
    public function testASubforumWithoutRolesStaysOpen($allowedRoles)
    {
        $subforum = $this->getMockPublicSubforum();
        if (!is_null($allowedRoles)) {
            $subforum->setAllowedRoles($allowedRoles);
        }

        $this->assertFalse($subforum->hasAllowedRoles());
        $this->assertTrue($this->getTestedClass($this->getMockClassicUser(), true)->hasSubforumAccess($subforum));
    }

    public function noRoles(): array
    {
        return [
            'new subforum' => [null],
            'empty list' => [[]],
            'one blank entry, as an empty admin field stored it' => [['']],
            'blank entries only' => [['', ' ']],
        ];
    }

    public function testFilterForumAccessRemovesTheSubforumsAnAnonymousReaderCannotSee()
    {
        $forum = (new Forum())->setName('forumName');
        $public = (new Subforum())->setName('public')->setForum($forum);
        $membersOnly = (new Subforum())->setName('members')->setForum($forum)->setAllowedRoles(['ROLE_USER']);

        // As Doctrine hands it over from findAll(): a collection, which
        // removeSubForum() needs (Forum itself starts without one).
        $subforums = new \ReflectionProperty(Forum::class, 'subForum');
        $subforums->setAccessible(true);
        $subforums->setValue($forum, new ArrayCollection([$public, $membersOnly]));

        $this->getTestedClass($this->getMockAnonymousUser(), true)->filterForumAccess([$forum]);

        $this->assertSame([$public], array_values($forum->getSubforum()->toArray()));
    }
}
