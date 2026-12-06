<?php

namespace Yosimitso\WorkingForumBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Yosimitso\WorkingForumBundle\DependencyInjection\Configuration;

/**
 * date_format is handed to Twig's date filter, which is PHP's date(): any
 * string is a format there, and what the check can catch is one that shows
 * nothing of the date. It used to refuse exactly 'Y-m-d'.
 */
class ConfigurationTest extends TestCase
{
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config + [
            'site_title' => 'Forum',
            'file_upload' => ['enable' => false],
            'thread_subscription' => ['enable' => false],
        ]]);
    }

    /**
     * @dataProvider validFormats
     */
    public function testAcceptsDateFormats(string $format)
    {
        $this->assertSame($format, $this->process(['date_format' => $format])['date_format']);
    }

    public function validFormats(): array
    {
        return [
            'ISO' => ['Y-m-d'],
            'default' => ['d/m/Y'],
            'without a year' => ['d/m'],
            'month name' => ['j F Y'],
            'escaped text' => ['\L\e d/m/Y'],
        ];
    }

    public function testTheDefaultFormatIsValid()
    {
        $this->assertSame('d/m/Y', $this->process([])['date_format']);
    }

    /**
     * @dataProvider invalidFormats
     */
    public function testRefusesAFormatWithoutAnyDateCharacter(string $format)
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('date_format');

        $this->process(['date_format' => $format]);
    }

    public function invalidFormats(): array
    {
        return [
            'separators only' => ['--/--'],
            'escaped characters only' => ['\Y\-\m'],
        ];
    }
}
