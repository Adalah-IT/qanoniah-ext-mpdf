<?php


namespace Mpdf;

class CacheTest extends \Yoast\PHPUnitPolyfills\TestCases\TestCase
{
	protected $basePath;
	protected $oldTmpMode;
	protected $oldUmask;
	protected $isWin = false;

	public function __construct($name = null, array $data = [], $dataName = '')
	{
		parent::__construct($name, $data, $dataName);

		$this->basePath = __DIR__ . "/../../";
		$this->isWin = DIRECTORY_SEPARATOR === '\\';
	}

	protected function path($relativeToRoot)
	{
		return $this->basePath . $relativeToRoot;
	}

	protected function set_up()
	{
		parent::set_up();

		$dir = $this->path("tmp");
		$this->oldTmpMode = fileperms($dir);
		$this->oldUmask = umask(0);
		chmod($dir, 0777);
	}

	protected function tear_down()
	{
		chmod($this->path("tmp"), $this->oldTmpMode);
		umask($this->oldUmask);

		parent::tear_down();
	}

	public function testCacheCreatesNonexistentDirectory()
	{
		$dir = $this->path("tmp/test1");

		try {
			new Cache($dir);

			$this->assertDirectoryExists($dir);

			$this->assertFileExists($dir);
		} finally {
			@rmdir($dir);
		}
	}

	public function testCreatedDirectoryIsWorldWritable()
	{
		$dir = $this->path("tmp/test2");

		try {
			new Cache($dir);

			$this->assertEquals(0777, fileperms($dir) & 0777);
		} finally {
			@rmdir($dir);
		}
	}

	public function testCacheCreatesDirectoriesRecursively()
	{
		$dir = $this->path("tmp/test3/subdir/subdir2");

		try {
			new Cache($dir);

			$this->assertDirectoryExists($dir);
		} finally {
			@rmdir($dir);
			@rmdir($this->path("tmp/test3/subdir"));
			@rmdir($this->path("tmp/test3"));
		}
	}

	public function testRecursivelyCreatedDirectoriesAreWorldWritable()
	{
		$dir = $this->path("tmp/test4/subdir/subdir2");

		try {
			new Cache($dir);

			foreach (array(
						 "tmp/test4/subdir/subdir2",
						 "tmp/test4/subdir",
						 "tmp/test4",
					 ) as $subdir) {
				$this->assertEquals(0777, fileperms($this->path($subdir)) & 0777);
			}
		} finally {
			@rmdir($dir);
			@rmdir($this->path("tmp/test4/subdir"));
			@rmdir($this->path("tmp/test4"));
		}
	}

	public function testCreatedDirectoryInheritsParentPermissions()
	{
		chmod($this->path("tmp"), 0755);

		$dir = $this->path("tmp/test5");

		try {
			new Cache($dir);

			$this->assertEquals($this->isWin ? 0777 : 0755, fileperms($dir) & 0777);
		} finally {
			@rmdir($dir);
		}
	}

	public function testRecursivelyCreatedDirectoriesInheritsParentPermissions()
	{
		chmod($this->path("tmp"), 0750);
		$dir = $this->path("tmp/test6/subdir/subdir2");

		try {
			new Cache($dir);

			foreach (array(
				"tmp/test6/subdir/subdir2",
				"tmp/test6/subdir",
				"tmp/test6",
			) as $subdir) {
				$this->assertEquals($this->isWin ? 0777 : 0750, fileperms($this->path($subdir)) & 0777);
			}
		} finally {
			@rmdir($dir);
			@rmdir($this->path("tmp/test6/subdir"));
			@rmdir($this->path("tmp/test6"));
		}
	}

	public function testRecursivelyCreatedDirectoriesInheritsParentPermissionsAndOverridesUmask()
	{
		/* Set a umask and verify the directory is created with umask-affected permissions */
		umask(0077);
		mkdir($this->path("tmp/test7a"), 0755);
		$this->assertEquals($this->isWin ? 0777 : 0700, fileperms($this->path("tmp/test7a")) & 0777);

		/* Now verify the umask is ignored when creating the cache */
		chmod($this->path("tmp"), 0755);
		$dir = $this->path("tmp/test7b/subdir/subdir2");

		try {
			new Cache($dir);

			foreach (array(
						 "tmp/test7b/subdir/subdir2",
						 "tmp/test7b/subdir",
						 "tmp/test7b",
					 ) as $subdir) {
				$this->assertEquals($this->isWin ? 0777 : 0755, fileperms($this->path($subdir)) & 0777);
			}
		} finally {
			@rmdir($dir);
			@rmdir($this->path("tmp/test7b/subdir"));
			@rmdir($this->path("tmp/test7b"));
			@rmdir($this->path("tmp/test7a"));
		}
	}

	public function testClearOldDeletesOnlyOldFiles()
	{
		$dir = $this->path("tmp/test8");

		try {
			$cache = new Cache($dir, 3600);
			touch($dir . '/old.svg', time() - 7200);
			touch($dir . '/new.svg');

			$cache->clearOld();

			$this->assertFileDoesNotExist($dir . '/old.svg');
			$this->assertFileExists($dir . '/new.svg');
		} finally {
			@unlink($dir . '/old.svg');
			@unlink($dir . '/new.svg');
			@rmdir($dir);
		}
	}

	public function testClearOldSkipsFileDeletedByAnotherProcess()
	{
		$dir = $this->path("tmp/test9");

		try {
			$cache = new CacheWithAnotherProcess($dir, 3600);
			$cache->anotherProcess = function ($path) {
				unlink($path);
			};
			touch($dir . '/old.svg', time() - 7200);

			$cache->clearOld();

			$this->assertFileDoesNotExist($dir . '/old.svg');
		} finally {
			@unlink($dir . '/old.svg');
			@rmdir($dir);
		}
	}

	public function testClearOldSkipsFileThatCannotBeDeleted()
	{
		$dir = $this->path("tmp/test10");

		try {
			$cache = new CacheWithAnotherProcess($dir, 3600);
			$cache->anotherProcess = function ($path) {
				// unlink() fails on a directory, as it does on a file another process has open on Windows
				unlink($path);
				mkdir($path);
				touch($path, time() - 7200);
			};
			touch($dir . '/old.svg', time() - 7200);

			$cache->clearOld();

			$this->assertDirectoryExists($dir . '/old.svg');
		} finally {
			@rmdir($dir . '/old.svg');
			@rmdir($dir);
		}
	}

	public function testWriteReportsFileThatCannotBeReplaced()
	{
		$dir = $this->path("tmp/test11");

		try {
			$cache = new Cache($dir);
			mkdir($dir . '/font.dat');
			$message = '';

			try {
				$cache->write('font.dat', 'data');
			} catch (MpdfException $e) {
				$message = $e->getMessage();
			}

			$this->assertStringContainsString('cannot be written', $message);
			$this->assertSame([$dir . '/font.dat'], glob($dir . '/*'));
		} finally {
			@rmdir($dir . '/font.dat');
			@rmdir($dir);
		}
	}

	public function testRemoveAcceptsFileThatIsAlreadyGone()
	{
		$dir = $this->path("tmp/test12");

		try {
			$cache = new Cache($dir);

			$this->assertTrue($cache->remove('font.dat'));
		} finally {
			@rmdir($dir);
		}
	}
}
