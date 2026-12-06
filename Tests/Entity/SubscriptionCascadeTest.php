<?php

namespace Yosimitso\WorkingForumBundle\Tests\Entity;

use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\Setup;
use PHPUnit\Framework\TestCase;
use Yosimitso\WorkingForumBundle\Entity\File;
use Yosimitso\WorkingForumBundle\Entity\Forum;
use Yosimitso\WorkingForumBundle\Entity\Post;
use Yosimitso\WorkingForumBundle\Entity\PostReport;
use Yosimitso\WorkingForumBundle\Entity\PostVote;
use Yosimitso\WorkingForumBundle\Entity\Subforum;
use Yosimitso\WorkingForumBundle\Entity\Subscription;
use Yosimitso\WorkingForumBundle\Entity\Thread;
use Yosimitso\WorkingForumBundle\Entity\User;
use Yosimitso\WorkingForumBundle\Entity\UserInterface;

/**
 * workingforum_subscription.thread_id references the thread, and nothing
 * removed a thread's subscriptions with it: deleting a thread somebody had
 * subscribed to - from the thread page, or by deleting its subforum or forum in
 * the admin - failed on that foreign key. Run against SQLite with foreign keys
 * enforced, as MySQL and PostgreSQL enforce them.
 */
class SubscriptionCascadeTest extends TestCase
{
    /**
     * @var EntityManager
     */
    private $em;

    protected function setUp(): void
    {
        // Only the Doctrine mapping is read here. The entities' validation
        // constraints are annotations too, and symfony/validator 7 no longer
        // ships them as such, so Doctrine's reader is told to skip them.
        AnnotationReader::addGlobalIgnoredNamespace('Symfony\Component\Validator\Constraints');

        $config = Setup::createAnnotationMetadataConfiguration([__DIR__.'/../../Entity'], true, null, null, false);

        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(UserInterface::class, SubscriptionCascadeTestUser::class, []);
        $eventManager = new EventManager();
        $eventManager->addEventSubscriber($resolver);

        $this->em = EntityManager::create(['driver' => 'pdo_sqlite', 'memory' => true], $config, $eventManager);
        $this->em->getConnection()->executeQuery('PRAGMA foreign_keys = ON');

        (new SchemaTool($this->em))->createSchema(array_map([$this->em, 'getClassMetadata'], [
            SubscriptionCascadeTestUser::class,
            Forum::class,
            Subforum::class,
            Thread::class,
            Post::class,
            PostVote::class,
            PostReport::class,
            File::class,
            Subscription::class,
        ]));
    }

    /**
     * @return array{Forum, Thread}
     */
    private function subscribedThread(): array
    {
        $author = (new SubscriptionCascadeTestUser())->setUsername('author');
        $reader = (new SubscriptionCascadeTestUser())->setUsername('reader');

        $forum = (new Forum())->setName('Forum');
        $forum->generateSlug('Forum');
        $subforum = (new Subforum())->setName('General')->setForum($forum)->setNbThread(1)->setNbPost(1);
        $forum->addSubForum($subforum);

        $thread = (new Thread($author, $subforum))->setLabel('A thread')->setSublabel('About it');
        $thread->setSlug('a-thread');
        $post = (new Post($author, $thread))->setContent('First post');
        $thread->addPost($post);

        foreach ([$author, $reader, $forum, $subforum, $thread, $post] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->persist(new Subscription($thread, $reader));
        $this->em->persist(new Subscription($thread, $author));
        $this->em->flush();
        $this->em->clear();

        return [$this->em->find(Forum::class, $forum->getId()), $this->em->find(Thread::class, $thread->getId())];
    }

    private function rowsIn(string $table): int
    {
        return (int) $this->em->getConnection()->executeQuery('SELECT COUNT(*) FROM '.$table)->fetchOne();
    }

    public function testDeletingASubscribedThreadDeletesItsSubscriptions(): void
    {
        [, $thread] = $this->subscribedThread();
        $this->assertSame(2, $this->rowsIn('workingforum_subscription'));

        // What ThreadService::delete() does once the counters are updated.
        $this->em->remove($thread);
        $this->em->flush();

        $this->assertSame(0, $this->rowsIn('workingforum_thread'));
        $this->assertSame(0, $this->rowsIn('workingforum_post'));
        $this->assertSame(0, $this->rowsIn('workingforum_subscription'));
    }

    public function testDeletingAForumWithASubscribedThreadGoesThrough(): void
    {
        [$forum] = $this->subscribedThread();

        // AdminForumController::deleteForumAction(): forum, subforums, threads.
        $this->em->remove($forum);
        $this->em->flush();

        $this->assertSame(0, $this->rowsIn('workingforum_forum'));
        $this->assertSame(0, $this->rowsIn('workingforum_thread'));
        $this->assertSame(0, $this->rowsIn('workingforum_subscription'));
        // The users stay.
        $this->assertSame(2, $this->rowsIn('wf_cascade_test_user'));
    }

    public function testTheSubscriptionPointsBackAtTheThreadsSubscriptions(): void
    {
        $mapping = $this->em->getClassMetadata(Subscription::class)->getAssociationMapping('thread');

        $this->assertSame('subscriptions', $mapping['inversedBy']);
        $this->assertSame('thread', $this->em->getClassMetadata(Thread::class)->getAssociationMapping('subscriptions')['mappedBy']);
    }
}

/**
 * The application's user, as the host maps it.
 *
 * @ORM\Entity()
 * @ORM\Table(name="wf_cascade_test_user")
 */
class SubscriptionCascadeTestUser extends User
{
}
