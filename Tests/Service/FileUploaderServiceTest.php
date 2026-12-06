<?php

namespace Yosimitso\WorkingForumBundle\Tests\Service;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Yosimitso\WorkingForumBundle\Service\FileUploaderService;
use Doctrine\ORM\EntityManager;
use Symfony\Component\Translation\Translator;
use Yosimitso\WorkingForumBundle\Entity\Post;

/**
 * Class FileUploaderTest
 *
 * @package Yosimitso\WorkingForumBundle\Tests\Util
 */
class FileUploaderServiceTest extends WebTestCase
{
    private $files;
    private $em;
    private $translator;
    private $post;

    public function setUp() : void
    {
        $file = $this->getMockBuilder(UploadedFile::class)
            ->setConstructorArgs(['C:\Users\MyUser\AppData\Local\Temp\php6BA8.tmp', 'picture_10201115386585046_1320686413_n.jpg', 'image/jpeg', true])
            ->getMock();

        $em = $this->getMockBuilder(EntityManager::class)
            ->disableOriginalConstructor()
            ->setMethods(['persist', 'flush'])
            ->getMock();

        // persist() and flush() return nothing: a stubbed `true` is refused by
        // the test double now that it checks the declared return type.
        $this->em = $em;

        $this->translator = $this->getMockBuilder(Translator::class)
                                ->disableOriginalConstructor()
                                ->setMethods(['trans'])
                                ->getMock();
        $this->translator->method('trans')->willReturn('an error occured');

        $this->post = $this->getMockBuilder(Post::class)
                                ->disableOriginalConstructor()
                                ->getMock();
        $this->files = [$file];
    }

    public function testUpload()
    {

        $config = [
            'enable' => true,
            'max_size_ko' => 10000,
            'accepted_format' => ['image/jpg', 'image/jpeg', 'image/png', 'image/gif', 'image/tiff', 'application/pdf'],
            'preview_file' => true
        ];
        $file = $this->getFileMock('C:\Users\MyUser\AppData\Local\Temp\php6BA8.tmp', 'picture_10201115386585046_1320686413_n.jpg', 'image/jpeg');
        $fileUploaderService = new FileUploaderService($this->em, $config, $this->translator);

        $test = $fileUploaderService->upload([$file], $this->post);
        $this->assertNotFalse($test);
    }

    public function testUploadWithNotAcceptedFormat()
    {
        $config = [
            'enable' => true,
            'max_size_ko' => 10000,
            'accepted_format' => ['image/gif', 'image/tiff', 'application/pdf'],
            'preview_file' => true
        ];
        $file = $this->getFileMock('C:\Users\MyUser\AppData\Local\Temp\php6BA8.tmp', 'picture_10201115386585046_1320686413_n.jpg', 'image/jpeg');
        $fileUploaderService = new FileUploaderService($this->em, $config, $this->translator);

        $this->expectException(\Exception::class); // FILE EXTENSION SHOULD NOT BE ACCEPTED
        $fileUploaderService->upload([$file], $this->post);
    }

    public function testUploadWithTwoFilesTooBig()
    {

        $config = [
            'enable' => true,
            'max_size_ko' => 10000,
            'accepted_format' => ['image/jpg', 'image/jpeg', 'image/png', 'image/gif', 'image/tiff', 'application/pdf'],
            'preview_file' => true
        ];

        $file = $this->getFileMock('C:\Users\MyUser\AppData\Local\Temp\php6BA8.tmp', 'picture_10201115386585046_1320686413_n.jpg', 'image/jpeg', 6294899);
        $fileUploaderService = new FileUploaderService($this->em, $config, $this->translator);

        $this->expectException(\Exception::class);
        $fileUploaderService->upload([$file, $file], $this->post);
    }

    public function testUploadWithInvalidName()
    {

        $config = [
            'enable' => true,
            'max_size_ko' => 10000,
            'accepted_format' => ['image/jpg', 'image/jpeg', 'image/png', 'image/gif', 'image/tiff', 'application/pdf'],
            'preview_file' => true
        ];
        $file = $this->getFileMock('C:\Users\MyUser\AppData\Local\Temp\php6BA8.tmp', 'picture/10201115386585046_1320686413_n.jpg', 'image/jpeg'); //INVALID ORIGINAL NAME
        $fileUploaderService = new FileUploaderService($this->em, $config, $this->translator);

        $this->expectException(\Exception::class);
        $test = $fileUploaderService->upload([$file], $this->post);
    }


    /**
     * The message names the file as it was sent. It was given the empty array
     * of regex matches instead, which the translator printed as "Array" with an
     * "Array to string conversion" warning - an exception where the debug error
     * handler turns warnings into exceptions, and its text is what the user saw.
     */
    public function testTheInvalidNameMessageNamesTheFileSent()
    {
        $config = [
            'enable' => true,
            'max_size_ko' => 10000,
            'accepted_format' => ['image/jpeg'],
            'preview_file' => true
        ];
        $file = $this->getFileMock('/tmp/php6BA8.tmp', 'mi foto.jpg', 'image/jpeg');

        $translator = $this->getMockBuilder(Translator::class)
            ->disableOriginalConstructor()
            ->setMethods(['trans'])
            ->getMock();
        $translator->expects($this->once())
            ->method('trans')
            ->with('forum.file_upload.error.invalid_filename', ['%filename%' => 'mi foto.jpg'], 'YosimitsoWorkingForumBundle')
            ->willReturn('Your filename is invalid : mi foto.jpg');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Your filename is invalid : mi foto.jpg');

        (new FileUploaderService($this->em, $config, $translator))->upload([$file], $this->post);
    }

    private function getFileMock($path, $originalName, $mimeType, $size = 629489)
    {
        $file = $this->getMockBuilder(UploadedFile::class)
            ->setConstructorArgs([$path, $originalName , $mimeType, true])
            ->setMethods(['getMimeType', 'getClientOriginalName', 'getError', 'getSize', 'move'])
            ->getMock();

        $movedFile = $this->getMockBuilder(UploadedFile::class)
            ->disableOriginalConstructor()
            ->setMethods(['getPath', 'getFilename'])
            ->getMock();

        $movedFile->method('getPath')->willReturn('wf_upload');
        $movedFile->method('getFilename')->willReturn('toto.jpg');

        $file->method('getMimeType')->willReturn($mimeType);
        $file->method('getClientOriginalName')->willReturn($originalName);
        // getError() is declared to return an int, the UPLOAD_ERR_* code.
        $file->method('getError')->willReturn(\UPLOAD_ERR_OK);
        $file->method('getSize')->willReturn($size);
        $file->method('move')->willReturn($movedFile);

        return $file;
    }
}