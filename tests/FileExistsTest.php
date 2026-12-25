<?php

namespace FileUtil\Tests;

use PHPUnit\Framework\TestCase;
use FileUtil\FileExists;

class FileExistsTest extends TestCase
{
    public function testFileExists()
    {
        $this->assertTrue(FileExists::fileExists(__DIR__ . '/FileExistsTest.php'));
        $this->assertFalse(FileExists::fileExists(__DIR__ . '/not-here.php'));
    }

    public function testFileExistsTryHarder()
    {
        if (function_exists('exec')) {
            $this->assertTrue(FileExists::fileExistsTryHarder(__DIR__ . '/FileExistsTest.php'));
            $this->assertFalse(FileExists::fileExistsTryHarder(__DIR__ . '/not-here.php'));
        }
    }

}
