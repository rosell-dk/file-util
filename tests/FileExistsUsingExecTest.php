<?php

namespace FileUtil\Tests;

use PHPUnit\Framework\TestCase;
use FileUtil\FileExistsUsingExec;

class FileExistsUsingExecTest extends TestCase
{
    public function testFileExists()
    {
        // FileExistsUsingExec relies on the Unix `ls` command, which
        // is not available under Windows cmd.exe.
        if (!function_exists('exec') || strpos(PHP_OS, 'WIN') === 0) {
            $this->markTestSkipped('exec() based check requires a Unix-like system with `ls`');
        }
        $this->assertTrue(FileExistsUsingExec::fileExists(__DIR__ . '/FileExistsTest.php'));
        $this->assertFalse(FileExistsUsingExec::fileExists(__DIR__ . '/not-here.php'));
    }

}
