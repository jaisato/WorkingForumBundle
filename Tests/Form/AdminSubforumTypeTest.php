<?php

namespace Yosimitso\WorkingForumBundle\Tests\Form;

use Symfony\Component\Form\Test\TypeTestCase;
use Yosimitso\WorkingForumBundle\Entity\Subforum;
use Yosimitso\WorkingForumBundle\Form\AdminSubforumType;

/**
 * The allowed roles are typed in the admin as a comma-separated list.
 */
class AdminSubforumTypeTest extends TypeTestCase
{
    private function submitRoles(?string $roles): Subforum
    {
        $subforum = new Subforum();
        $form = $this->factory->create(AdminSubforumType::class, $subforum);
        $form->submit(['name' => 'General', 'allowedRoles' => $roles]);

        $this->assertTrue($form->isSynchronized());

        return $subforum;
    }

    /**
     * @dataProvider typedRoles
     */
    public function testBlankEntriesAreNotStoredAsRoles(?string $typed, array $stored)
    {
        $this->assertSame($stored, $this->submitRoles($typed)->getAllowedRoles());
    }

    public function typedRoles(): array
    {
        return [
            'empty field' => [null, []],
            'empty string' => ['', []],
            'one role' => ['ROLE_ADMIN', ['ROLE_ADMIN']],
            'spaces around' => [' ROLE_ADMIN , ROLE_MODERATOR ', ['ROLE_ADMIN', 'ROLE_MODERATOR']],
            'leading comma' => [' , ROLE_ADMIN', ['ROLE_ADMIN']],
            'double comma' => ['ROLE_ADMIN,,ROLE_MODERATOR', ['ROLE_ADMIN', 'ROLE_MODERATOR']],
            'trailing comma' => ['ROLE_ADMIN,', ['ROLE_ADMIN']],
        ];
    }

    public function testTheStoredRolesAreShownBackAsTyped()
    {
        $subforum = (new Subforum())->setAllowedRoles(['ROLE_ADMIN', 'ROLE_MODERATOR']);

        $view = $this->factory->create(AdminSubforumType::class, $subforum)->createView();

        $this->assertSame('ROLE_ADMIN,ROLE_MODERATOR', $view['allowedRoles']->vars['value']);
    }
}
