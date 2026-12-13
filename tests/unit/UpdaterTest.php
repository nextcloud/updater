<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace NC\Updater\Tests;

use NC\Updater\Updater;
use PHPUnit\Framework\TestCase;

class UpdaterTest extends TestCase {
	private string $root;
	private string $nextcloudDir;
	private string $dataDir;

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/nextcloud-updater-test-' . bin2hex(random_bytes(4));
		$this->nextcloudDir = $this->root . '/nextcloud';
		$this->dataDir = $this->root . '/data';
		mkdir($this->nextcloudDir . '/updater', 0755, true);
		mkdir($this->nextcloudDir . '/config', 0755, true);
		mkdir($this->dataDir, 0755, true);

		file_put_contents($this->nextcloudDir . '/config/config.php', '<?php $CONFIG = ' . var_export([
			'datadirectory' => $this->dataDir,
			'version' => '33.0.0.1',
			'instanceid' => 'testid',
		], true) . ';');
	}

	protected function tearDown(): void {
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($items as $item) {
			$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
		}
		rmdir($this->root);
	}

	public function testConstructorRejectsAMissingDirectory(): void {
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Invalid baseDir provided');
		new Updater($this->root . '/missing/updater');
	}

	/**
	 * A file whose path contains the installation path again was backed up
	 * to its parent folder, and the copy failed
	 *
	 * @see https://github.com/nextcloud/updater/issues/711
	 */
	public function testCreateBackupKeepsPathsContainingTheInstallationPath(): void {
		$file = $this->nextcloudDir . '/core/doc' . $this->nextcloudDir . '.html';
		mkdir(dirname($file), 0755, true);
		file_put_contents($file, 'docs');

		(new Updater($this->nextcloudDir . '/updater'))->createBackup();

		$backups = glob($this->dataDir . '/updater-testid/backups/nextcloud-33.0.0.1-*', GLOB_ONLYDIR);
		$this->assertCount(1, $backups);
		$this->assertSame('docs', file_get_contents($backups[0] . '/core/doc' . $this->nextcloudDir . '.html'));
	}
}
