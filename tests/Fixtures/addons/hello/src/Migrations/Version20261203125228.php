<?php

declare(strict_types=1);

namespace Hello\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The hello module's table, generated from its mapping by the project's
 * `migrations:diff --namespace='Hello\Migrations'`, which restricts the
 * comparison to hello_ tables. It is committed as it came out; only this
 * description is added by hand.
 *
 * bin/trilobit builds the modules config/modules.neon declares, and this
 * module is not among them, so the console was started from a build that
 * has it - every declared module and this one switched on - over an empty
 * database of its own, migrated first. From the root, inside the php
 * container, a script of the following lines run with `php` once:
 *
 *     $loader = require 'vendor/autoload.php';
 *     $loader->addPsr4('Hello\\', 'tests/Fixtures/addons/hello/src/');
 *     $schema = Trilobit\Tests\Database::schemaFor(Hello\Domain\Marker::class, 'migration');
 *     $console = Trilobit\Core\Bootstrap::boot(Trilobit\Tests\AddOns::allOnWithHello())
 *         ->getByType(Contributte\Console\Application::class);
 *     $console->setAutoExit(false);
 *     $console->run(new Symfony\Component\Console\Input\ArrayInput(['command' => 'migrations:migrate', '--no-interaction' => true]));
 *     $console->run(new Symfony\Component\Console\Input\ArrayInput(['command' => 'migrations:diff', '--namespace' => 'Hello\Migrations', '--no-interaction' => true]));
 *     Trilobit\Tests\Database::drop($schema);
 */
final class Version20261203125228 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE hello_marker (id INT AUTO_INCREMENT NOT NULL, installed_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE hello_marker');
    }
}
