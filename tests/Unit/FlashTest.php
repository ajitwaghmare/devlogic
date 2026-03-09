<?php

/**
 * Unit Tests for Flash Helper
 *
 * Tests session-based flash message operations: set, get, clear,
 * typed shortcuts (success, error, warning, info).
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class FlashTest extends TestCase
{
    protected function setUp(): void
    {
        // Reset session flash messages before each test
        unset($_SESSION['flash_messages']);
    }

    // ------------------------------------------------------------------
    // Basic set/get
    // ------------------------------------------------------------------

    public function testSetAddsMessageToSession(): void
    {
        Flash::set('success', 'Test message');

        $this->assertArrayHasKey('flash_messages', $_SESSION);
        $this->assertCount(1, $_SESSION['flash_messages']);
        $this->assertEquals('success', $_SESSION['flash_messages'][0]['type']);
        $this->assertEquals('Test message', $_SESSION['flash_messages'][0]['message']);
    }

    public function testGetReturnsMessagesAndClearsThem(): void
    {
        Flash::set('error', 'Error message');
        Flash::set('info', 'Info message');

        $messages = Flash::get();

        $this->assertCount(2, $messages);
        $this->assertEquals('error', $messages[0]['type']);
        $this->assertEquals('info', $messages[1]['type']);

        // Session should be cleared after get()
        $this->assertArrayNotHasKey('flash_messages', $_SESSION);
    }

    public function testGetReturnsEmptyArrayWhenNoMessages(): void
    {
        $messages = Flash::get();

        $this->assertIsArray($messages);
        $this->assertEmpty($messages);
    }

    public function testMultipleSetAddsMultipleMessages(): void
    {
        Flash::set('success', 'First');
        Flash::set('error', 'Second');
        Flash::set('warning', 'Third');

        $this->assertCount(3, $_SESSION['flash_messages']);
    }

    // ------------------------------------------------------------------
    // hasMessages
    // ------------------------------------------------------------------

    public function testHasMessagesReturnsFalseWhenEmpty(): void
    {
        $this->assertFalse(Flash::hasMessages());
    }

    public function testHasMessagesReturnsTrueWhenMessagesExist(): void
    {
        Flash::set('info', 'A message');

        $this->assertTrue(Flash::hasMessages());
    }

    public function testHasMessagesReturnsFalseAfterGet(): void
    {
        Flash::set('info', 'A message');
        Flash::get(); // consume

        $this->assertFalse(Flash::hasMessages());
    }

    // ------------------------------------------------------------------
    // Typed shortcuts
    // ------------------------------------------------------------------

    public function testSuccessSetsSuccessType(): void
    {
        Flash::success('It worked');

        $messages = Flash::get();
        $this->assertCount(1, $messages);
        $this->assertEquals('success', $messages[0]['type']);
        $this->assertEquals('It worked', $messages[0]['message']);
    }

    public function testErrorSetsErrorType(): void
    {
        Flash::error('Something failed');

        $messages = Flash::get();
        $this->assertEquals('error', $messages[0]['type']);
        $this->assertEquals('Something failed', $messages[0]['message']);
    }

    public function testWarningSetsWarningType(): void
    {
        Flash::warning('Be careful');

        $messages = Flash::get();
        $this->assertEquals('warning', $messages[0]['type']);
        $this->assertEquals('Be careful', $messages[0]['message']);
    }

    public function testInfoSetsInfoType(): void
    {
        Flash::info('FYI');

        $messages = Flash::get();
        $this->assertEquals('info', $messages[0]['type']);
        $this->assertEquals('FYI', $messages[0]['message']);
    }

    // ------------------------------------------------------------------
    // Edge cases
    // ------------------------------------------------------------------

    public function testSetWithEmptyMessage(): void
    {
        Flash::set('success', '');

        $messages = Flash::get();
        $this->assertCount(1, $messages);
        $this->assertEquals('', $messages[0]['message']);
    }

    public function testSetWithHtmlContent(): void
    {
        Flash::set('info', '<b>Bold</b> text');

        $messages = Flash::get();
        $this->assertEquals('<b>Bold</b> text', $messages[0]['message']);
    }

    public function testGetCalledTwiceReturnsEmptyOnSecondCall(): void
    {
        Flash::set('success', 'Once');

        $first = Flash::get();
        $second = Flash::get();

        $this->assertCount(1, $first);
        $this->assertEmpty($second);
    }

    public function testMultipleTypesCanBeInterleaved(): void
    {
        Flash::success('S1');
        Flash::error('E1');
        Flash::success('S2');
        Flash::warning('W1');

        $messages = Flash::get();
        $this->assertCount(4, $messages);
        $this->assertEquals('success', $messages[0]['type']);
        $this->assertEquals('error', $messages[1]['type']);
        $this->assertEquals('success', $messages[2]['type']);
        $this->assertEquals('warning', $messages[3]['type']);
    }
}
