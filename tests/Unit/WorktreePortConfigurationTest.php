<?php

declare(strict_types=1);

namespace CrazyGoat\FoundationDB\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WorktreePortConfigurationTest extends TestCase
{
    #[Test]
    public function worktreeSetupCreatesOverridesForAllComposeHostPorts(): void
    {
        $script = $this->repoFile('bin/worktree.sh');

        // The discovery must match both default forms: a literal
        // (${NAME_PORT:-4500}) and the nested variable the compose file uses
        // since #189 (${NAME_PORT:-${NAME_CONTAINER_PORT}}). Requiring digits
        // after :- finds nothing in the nested form, and two worktrees then
        // publish the same host ports.
        self::assertStringContainsString("grep -rhoE '\\\$\\{[A-Z0-9_]*PORT[A-Z0-9_]*:-'", $script);
        self::assertStringContainsString('export COMPOSE_PROJECT_NAME="$project" COMPOSE_ENV_FILES="$PWD/.env.worktree"', $script);

        // The same discovery over the real compose file finds every host
        // port variable and no container port variable.
        $compose = $this->repoFile('docker-compose.yml');
        preg_match_all('/\$\{([A-Z0-9_]*PORT[A-Z0-9_]*):-/', $compose, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);
        self::assertSame(
            ['FDB_COORD_1_PORT', 'FDB_COORD_2_PORT', 'FDB_COORD_3_PORT', 'FDB_SERVER_1_PORT', 'FDB_SERVER_2_PORT'],
            $names,
            'worktree discovery must find the five host port overrides in docker-compose.yml',
        );
    }

    #[Test]
    public function teardownLoadsBaseAndWorktreeEnvironmentAndFailsClosed(): void
    {
        $clusterScript = $this->repoFile('bin/host-cluster-file.sh');
        $teardown = $this->repoFile('bin/worktree-teardown.sh');

        // Both env files load, and only into variables the shell does not
        // already set (Compose precedence: exported values win). Sourcing
        // .env unconditionally would clobber an exported port override.
        self::assertStringContainsString('load_env_file .env', $clusterScript);
        self::assertStringContainsString('load_env_file .env.worktree', $clusterScript);
        self::assertStringContainsString('[ -z "${!key+x}" ]', $clusterScript);
        self::assertStringContainsString('docker compose config >/dev/null', $teardown);
        self::assertStringContainsString('docker compose down -v --remove-orphans', $teardown);
        self::assertStringNotContainsString('|| true', $teardown);
    }

    #[Test]
    public function configuredPortsAreUsedWithoutHardcodingTheOldValues(): void
    {
        $ci = $this->repoFile('.github/workflows/ci.yml');

        self::assertStringContainsString('bin/host-cluster-file.sh > fdb.cluster', $ci);
        self::assertStringContainsString('FDB_REBOOT_TEST_IP=${SERVER1_IP}:${FDB_SERVER_1_CONTAINER_PORT}', $ci);
        self::assertStringNotContainsString('127.0.0.1:4500,127.0.0.1:4501,127.0.0.1:4502', $ci);
        self::assertStringNotContainsString('SERVER1_IP}:4510', $ci);
    }

    private function repoFile(string $relative): string
    {
        $path = dirname(__DIR__, 2) . '/' . $relative;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException(sprintf('unable to read %s', $relative));
        }

        return $contents;
    }
}
