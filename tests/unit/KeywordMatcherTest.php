<?php

use App\Libraries\KeywordBot;
use App\Libraries\KeywordMatcher;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class KeywordMatcherTest extends CIUnitTestCase
{
    public function testContainsMatchesWholeWordsOnly(): void
    {
        foreach (['hi', 'Hi there', 'ok hi!', 'say hi, please'] as $message) {
            $this->assertTrue(KeywordMatcher::matches($message, 'hi', 'contains'), $message);
        }
        foreach (['this', 'nahi', 'which', 'chip'] as $message) {
            $this->assertFalse(KeywordMatcher::matches($message, 'hi', 'contains'), $message);
        }
    }

    public function testContainsAnyKeepsTheOldSubstringBehaviour(): void
    {
        $this->assertTrue(KeywordMatcher::matches('this', 'hi', 'contains_any'));
        $this->assertTrue(KeywordMatcher::matches('nahi', 'hi', 'contains_any'));
        $this->assertFalse(KeywordMatcher::matches('hello', 'bye', 'contains_any'));
    }

    public function testExactAndStartsWith(): void
    {
        $this->assertTrue(KeywordMatcher::matches('Hi!', 'hi', 'exact'));
        $this->assertFalse(KeywordMatcher::matches('hi there', 'hi', 'exact'));
        $this->assertTrue(KeywordMatcher::matches('hi mangesh', 'hi', 'starts_with'));
        $this->assertFalse(KeywordMatcher::matches('hindi', 'hi', 'starts_with'));
    }

    public function testSeveralKeywordsAndUnicode(): void
    {
        $this->assertTrue(KeywordMatcher::matches('mala namaste', 'hi, namaste', 'contains'));
        $this->assertTrue(KeywordMatcher::matches('हाय नमस्ते', 'नमस्ते', 'contains'));
    }

    public function testSameKeywordAnswersTheSameContactOncePerMinute(): void
    {
        $bot    = (new ReflectionClass(KeywordBot::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($bot, 'claimReplySlot');
        $method->setAccessible(true);

        $contactId = random_int(100000, 900000);
        $this->assertTrue($method->invoke($bot, $contactId, 5));
        $this->assertFalse($method->invoke($bot, $contactId, 5));
        $this->assertTrue($method->invoke($bot, $contactId, 6), 'another keyword is not blocked');
        $this->assertTrue($method->invoke($bot, $contactId + 1, 5), 'another contact is not blocked');
    }
}
