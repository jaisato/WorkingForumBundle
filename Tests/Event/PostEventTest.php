<?php

namespace Yosimitso\WorkingForumBundle\Tests\Event;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Event\LifecycleEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yosimitso\WorkingForumBundle\Entity\Post;
use Yosimitso\WorkingForumBundle\Entity\Subscription;
use Yosimitso\WorkingForumBundle\Entity\Thread;
use Yosimitso\WorkingForumBundle\Entity\User;
use Yosimitso\WorkingForumBundle\Event\PostEvent;
use Yosimitso\WorkingForumBundle\Service\SubscriptionService;

/**
 * Ticking "subscribe" when posting subscribes the author once the post is
 * saved (postPersist). The entity manager that takes was only picked up in
 * prePersist, and there only with flood protection on.
 */
class PostEventTest extends TestCase
{
    private function postAskingForASubscription(): Post
    {
        $author = $this->getMockForAbstractClass(User::class);
        $post = new Post($author, new Thread($author));
        $post->setAddSubscription(true);

        return $post;
    }

    private function entityManagerExpectingASubscription(Post $post): EntityManagerInterface
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Subscription::class)->willReturn($repository);
        $em->expects($this->once())->method('persist')->with($this->callback(function ($subscription) use ($post) {
            return $subscription instanceof Subscription
                && $subscription->getThread() === $post->getThread()
                && $subscription->getUser() === $post->getUser();
        }));
        $em->expects($this->once())->method('flush');

        return $em;
    }

    private function listener(int $floodSeconds): PostEvent
    {
        return new PostEvent(
            $floodSeconds,
            $this->createMock(TranslatorInterface::class),
            $this->createMock(SubscriptionService::class),
            ['enable' => true]
        );
    }

    /**
     * post_flood_sec: 0 switches flood protection off, and prePersist() then
     * returned before setting the entity manager: an Error on an uninitialised
     * property, which the controllers' catch (\Exception) does not catch.
     */
    public function testSubscribesTheAuthorWithFloodProtectionOff()
    {
        $post = $this->postAskingForASubscription();
        $em = $this->entityManagerExpectingASubscription($post);
        $listener = $this->listener(0);

        $listener->prePersist(new LifecycleEventArgs($post, $em));
        $listener->postPersist(new LifecycleEventArgs($post, $em));
    }

    public function testSubscribesTheAuthorWithFloodProtectionOn()
    {
        $post = $this->postAskingForASubscription();
        $em = $this->entityManagerExpectingASubscription($post);
        $listener = $this->listener(30);

        $listener->prePersist(new LifecycleEventArgs($post, $em));
        $listener->postPersist(new LifecycleEventArgs($post, $em));
    }
}
