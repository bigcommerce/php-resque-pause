<?php
namespace Resque\Plugins\Tests\Integration;

use Resque;
use Resque\Plugins\Pause;
use PHPUnit_Framework_TestCase;
use Resque_Job;

/**
 * Class PauseTestBase Provides all cases for testing the Pause class
 * @package Resque\Plugins\Tests\Integration
 */
class PauseTestBase extends PHPUnit_Framework_TestCase
{
    /** @var Pause */
    protected $pauser = null;

    protected static function setupRedis()
    {
        $testMisc = realpath(__DIR__ . '/misc/');
        $redisConf = "$testMisc/redis.conf";

        // Attempt to start our own redis instance for tesitng.
        exec('which redis-server', $output, $returnVar);
        if ($returnVar != 0) {
            echo "Cannot find redis-server in path. Please make sure redis is installed.\n";
            exit(1);
        }

        exec("cd $testMisc; redis-server $redisConf", $output, $returnVar);
        usleep(500000); // Wait to for the server to start
        if ($returnVar != 0) {
            echo "Cannot start redis-server.\n";
            exit(1);
        }
    }

    protected static function getRedisPort()
    {
        $testMisc = realpath(__DIR__ . '/misc/');
        $redisConf = "$testMisc/redis.conf";

        // Get redis port from conf
        $config = file_get_contents($redisConf);
        if (!preg_match('#^\s*port\s+([0-9]+)#m', $config, $matches)) {
            echo "Could not determine redis port from redis.conf";
            exit(1);
        }
        return $matches[1];
    }

    public function setUp()
    {
        Resque::redis()->flushAll();
        $this->pauser = new Pause();
    }

    public function testPause()
    {
        // Pause non-paused queue
        Resque::enqueue('upgrade:test', 'test');
        Resque::enqueue('upgrade:test', 'test');
        $this->assertEquals(2, Resque::size('upgrade:test'));
        $this->assertTrue($this->pauser->pause('upgrade:test'));
        $this->assertEquals(0, Resque::size('upgrade:test'));

        // Pause paused queue
        $this->assertTrue($this->pauser->pause('upgrade:test'));

        // Pause non-existent queue
        $this->assertTrue($this->pauser->pause('upgrade:test2'));
    }

    public function testResume()
    {
        // Resume paused queue
        Resque::enqueue('upgrade:test3', 'test');
        Resque::enqueue('upgrade:test3', 'test');
        $this->pauser->pause('upgrade:test3');
        $this->assertTrue($this->pauser->resume('upgrade:test3'));
        $this->assertEquals(2, Resque::size('upgrade:test3'));

        // Resume non-paused queue
        Resque::enqueue('upgrade:test4', 'test');
        $this->assertTrue($this->pauser->resume('upgrade:test4'));

        // Resume non-existent queue
        $this->assertTrue($this->pauser->resume('upgrade:idontexist'));
    }

    public function testIsPaused()
    {
        // Paused queue
        Resque::enqueue('upgrade:test5', 'test');
        $this->pauser->pause('upgrade:test5');
        $this->assertTrue($this->pauser->isPaused('upgrade:test5'));

        // Non-paused queue
        Resque::enqueue('upgrade:test6', 'test');
        $this->assertFalse($this->pauser->isPaused('upgrade:test6'));

        // Paused and resumed queue
        Resque::enqueue('upgrade:test7', 'test');
        $this->pauser->pause('upgrade:test7');
        $this->assertTrue($this->pauser->isPaused('upgrade:test7'));
        $this->pauser->resume('upgrade:test7');
        $this->assertFalse($this->pauser->isPaused('upgrade:test7'));

        // Non-existent queue
        $this->assertFalse($this->pauser->isPaused('upgrade:istilldontexist'));
    }

    public function testPauseCallback()
    {
        $this->pauser->pause('upgrade:test8');
        Resque::enqueue('upgrade:test8', 'test');

        $this->assertEquals(0, Resque::redis()->llen('queue:upgrade:test8'));
        $this->assertEquals(1, Resque::redis()->llen('temp:upgrade:test8'));
    }

    public function testJobEnqueuedWhilePausedKeepsArgsAfterResume()
    {
        $args = array('store_id' => '100', 'to_version' => 'releases/1');

        $this->pauser->pause('upgrade:test9');
        Resque::enqueue('upgrade:test9', 'test', $args);
        $this->pauser->resume('upgrade:test9');

        $job = Resque_Job::reserve('upgrade:test9');
        $this->assertInstanceOf('Resque_Job', $job);
        $this->assertEquals($args, $job->getArguments());
    }
}
