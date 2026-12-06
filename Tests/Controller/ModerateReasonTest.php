<?php

namespace Yosimitso\WorkingForumBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Yosimitso\WorkingForumBundle\Controller\Admin\AdminReportController;
use Yosimitso\WorkingForumBundle\Entity\Post;

/**
 * The reason a moderator gives is shown under the censored post and in the
 * report history, through Twig's autoescaping. The controller stored it
 * HTML-encoded and the entity handed it back that way, so it was escaped twice:
 * "Publicación duplicada" read "Publicaci&oacute;n duplicada" on the page.
 */
class ModerateReasonTest extends TestCase
{
    private const REASON = 'Publicación duplicada: "léela" antes & <b>no</b> repitas';

    private function moderate(Post $post, string $reason): void
    {
        $repository = $this->getMockBuilder(EntityRepository::class)
            ->disableOriginalConstructor()
            ->addMethods(['findOneById'])
            ->getMock();
        $repository->method('findOneById')->willReturn($post);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $controller = new AdminReportController();
        $property = new \ReflectionProperty($controller, 'em');
        $property->setAccessible(true);
        $property->setValue($controller, $em);
        // No token manager: the host application without CSRF protection.
        $controller->setCsrfTokenManager(null);

        $response = $controller->reportActionModerateAction(new Request([], ['reason' => $reason, 'postId' => 1]));

        $this->assertSame(200, $response->getStatusCode());
    }

    private function render(Post $post): string
    {
        // The line of Post/post.html.twig that shows the reason.
        $twig = new Environment(new ArrayLoader(['reason' => '<p class="wf_moderate">{{ post.moderateReason }}</p>']));

        return $twig->render('reason', ['post' => $post]);
    }

    public function testTheReasonReadsBackAsTheModeratorWroteIt()
    {
        $post = new Post();
        $this->moderate($post, self::REASON);

        $this->assertSame(self::REASON, $post->getModerateReason());
        $this->assertSame(
            '<p class="wf_moderate">'.htmlspecialchars(self::REASON, ENT_QUOTES, 'UTF-8').'</p>',
            $this->render($post)
        );
    }

    /**
     * Reasons saved before this change are in the database HTML-encoded, as
     * the controller wrote them; they read back as text too.
     */
    public function testAReasonStoredByThePreviousVersionReadsBackAsText()
    {
        $post = new Post();
        $property = new \ReflectionProperty(Post::class, 'moderateReason');
        $property->setAccessible(true);
        $property->setValue($post, htmlentities(self::REASON));

        $this->assertSame(self::REASON, $post->getModerateReason());
        $this->assertStringContainsString('Publicación duplicada', $this->render($post));
        $this->assertStringContainsString('&lt;b&gt;no&lt;/b&gt;', $this->render($post));
    }

    public function testAPostThatWasNotModeratedHasNoReason()
    {
        $post = new Post();

        $this->assertNull($post->getModerateReason());
        $this->assertNull($post->setModerateReason(null)->getModerateReason());
    }
}
