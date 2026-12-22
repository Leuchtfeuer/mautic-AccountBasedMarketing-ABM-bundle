<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\EventListener;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\PluginBundle\Entity\Plugin;
use Mautic\PluginBundle\Event\PluginInstallEvent;
use Mautic\PluginBundle\Event\PluginUpdateEvent;
use Mautic\PluginBundle\PluginEvents;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class PluginInstallSubscriberFunctionalTest extends MauticMysqlTestCase
{
    private ?string $envPrefix;

    private ?string $serverPrefix;

    protected function setUp(): void
    {
        parent::setUp();

        // A db_table_prefix in local.php sets only the MAUTIC_TABLE_PREFIX constant, the env var stays empty.
        $this->envPrefix                = $_ENV['MAUTIC_TABLE_PREFIX'] ?? null;
        $this->serverPrefix             = $_SERVER['MAUTIC_TABLE_PREFIX'] ?? null;
        $_ENV['MAUTIC_TABLE_PREFIX']    = '';
        $_SERVER['MAUTIC_TABLE_PREFIX'] = '';
    }

    protected function beforeTearDown(): void
    {
        $_ENV['MAUTIC_TABLE_PREFIX']    = $this->envPrefix;
        $_SERVER['MAUTIC_TABLE_PREFIX'] = $this->serverPrefix;
    }

    public function testInstallWithExistingTablesUsesTablePrefixFromLocalConfig(): void
    {
        // Without the fix, the subscriber creates an unprefixed company_segments table whose foreign key
        // to the unprefixed categories table fails with errno 150 "Foreign key constraint is incorrectly formed".
        $this->dispatch(new PluginInstallEvent($this->createAbmPlugin(), null, true), PluginEvents::ON_PLUGIN_INSTALL);

        $schemaManager = $this->connection->createSchemaManager();
        $this->assertTrue($schemaManager->tablesExist([MAUTIC_TABLE_PREFIX.'company_segments']));
        // Also catches the bug when the foreign key succeeds, e.g. if an unprefixed categories table exists.
        $this->assertFalse($schemaManager->tablesExist(['company_segments']));
    }

    public function testUpdateMigrationsUseTablePrefixFromLocalConfig(): void
    {
        $event = new PluginUpdateEvent($this->createAbmPlugin(), '7.0.0', null, null);

        // Without the fix, the core runs the migrations with an empty prefix and Version_7_1_0 fails with "table already exists".
        $this->dispatch($event, PluginEvents::ON_PLUGIN_UPDATE);

        $this->assertTrue($event->isPropagationStopped());
    }

    private function createAbmPlugin(): Plugin
    {
        $plugin = new Plugin();
        $plugin->setName('ABM (Account Based Marketing) by Leuchtfeuer');
        $plugin->setBundle('LeuchtfeuerAccountBasedMarketingAbmBundle');

        return $plugin;
    }

    private function dispatch(object $event, string $eventName): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)->dispatch($event, $eventName);
    }
}
