<?php
namespace JmesPath\Tests;

use JmesPath\AstRuntime;
use JmesPath\Env;
use JmesPath\Utils;
use PHPUnit\Framework\TestCase;

class UtilsTest extends TestCase
{
    public static function typeProvider(): array
    {
        return [
            ['a', 'string'],
            [10, 'number'],
            [1.0, 'number'],
            [true, 'boolean'],
            [false, 'boolean'],
            [[], 'array'],
            [[1, 2], 'array'],
            [['a' => 1], 'object'],
            [['a' => 1, 0 => 2], 'object'],
            [new \stdClass(), 'object'],
            [function () {}, 'expression'],
            [new \ArrayObject(), 'array'],
            [new \ArrayObject([1, 2]), 'array'],
            [new \ArrayObject(['foo' => 'bar']), 'object'],
            [new _TestStr(), 'string']
        ];
    }

    /**
     * @dataProvider typeProvider
     */
    public function testGetsTypes($given, string $type): void
    {
        $this->assertEquals($type, Utils::type($given));
    }

    public function testThrowsForInvalidArg(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Utils::type(new _TestClass());
    }

    public function testThrowsInvalidArgumentForPlainObjects(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Utils::type(new _TestPlainClass());
    }

    public function testThrowsInvalidArgumentForResources(): void
    {
        $resource = fopen('php://memory', 'r');

        try {
            $this->expectException(\InvalidArgumentException::class);
            Utils::type($resource);
        } finally {
            fclose($resource);
        }
    }

    public function testTypeFunctionThrowsInvalidArgumentForResources(): void
    {
        $resource = fopen('php://memory', 'r');

        try {
            $this->expectException(\InvalidArgumentException::class);
            Env::search('type(@)', $resource);
        } finally {
            fclose($resource);
        }
    }

    public static function isArrayProvider(): array
    {
        return [
            [[], true],
            [[1, 2], true],
            [['a' => 1], false],
            [['a' => 1, 0 => 2], false],
            [new _TestClass(), false],
            [new \ArrayObject(['a' => 'b']), false],
            [new \ArrayObject([1]), true],
            [new \stdClass(), false]
        ];
    }

    /**
     * @dataProvider isArrayProvider
     */
    public function testChecksIfArray($given, bool $result)
    {
        $this->assertSame($result, Utils::isArray($given));
    }

    public static function isObjectProvider(): array
    {
        return [
            [[], true],
            [[1, 2], false],
            [['a' => 1], true],
            [['a' => 1, 0 => 2], true],
            [new _TestClass(), false],
            [new \ArrayObject(['a' => 'b']), true],
            [new \ArrayObject([1]), false],
            [new \stdClass(), true]
        ];
    }

    /**
     * @dataProvider isObjectProvider
     */
    public function testChecksIfObject($given, $result): void
    {
        $this->assertSame($result, Utils::isObject($given));
    }

    public function testTypeChecksIgnoreInternalPointer(): void
    {
        $list = [1, 2];
        end($list);

        $this->assertSame('array', Utils::type($list));
        $this->assertTrue(Utils::isArray($list));
        $this->assertFalse(Utils::isObject($list));
    }

    public static function isTruthyProvider(): array
    {
        return [
            [0, true],
            [0.0, true],
            [-0.0, true],
            ['0', true],
            ['0.0', true],
            [1, true],
            ['a', true],
            [[0], true],
            [new \ArrayObject([0]), true],
            [(object) ['a' => 1], true],
            [null, false],
            [false, false],
            ['', false],
            [[], false],
            [new \ArrayObject(), false],
            [new \stdClass(), false],
        ];
    }

    /**
     * @dataProvider isTruthyProvider
     */
    public function testChecksTruthiness($given, bool $result): void
    {
        $this->assertSame($result, Utils::isTruthy($given));
    }

    public function testGetsElementsAsArray(): void
    {
        $this->assertSame([1, 2], Utils::toArray([1, 2]));
        $this->assertSame(['a' => 1], Utils::toArray((object) ['a' => 1]));
        $this->assertSame(['a' => 1], Utils::toArray(new \ArrayObject(['a' => 1])));
        $this->assertSame([1, 2], Utils::toArray(new \ArrayIterator([1, 2])));
    }

    public function testThrowsWhenElementsCannotBeListed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to list the elements of ' . _TestClass::class);

        Utils::toArray(new _TestClass());
    }

    public function testHasStableSort(): void
    {
        $data = [new _TestStr(), new _TestStr(), 0, 10, 2];
        $result = Utils::stableSort($data, function ($a, $b) {
            $a = (int) (string) $a;
            $b = (int) (string) $b;
            return $a > $b ? -1 : ($a == $b ? 0 : 1);
        });
        $this->assertSame($data[0], $result[0]);
        $this->assertSame($data[1], $result[1]);
        $this->assertEquals(10, $result[2]);
        $this->assertEquals(2, $result[3]);
        $this->assertEquals(0, $result[4]);
    }

    public function testComparesValuesUsingJsonSemantics(): void
    {
        $this->assertTrue(Utils::isEqual(1, 1.0));
        $this->assertTrue(Utils::isEqual(['a' => 1], (object) ['a' => 1.0]));
        $this->assertTrue(Utils::isEqual(
            (object) ['a' => (object) ['b' => 1]],
            (object) ['a' => (object) ['b' => 1]]
        ));
        $this->assertTrue(Utils::isEqual(['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1]));
        $this->assertTrue(Utils::isEqual([], new \stdClass()));
        $this->assertFalse(Utils::isEqual(['a' => 1], ['a' => 2]));
        $this->assertFalse(Utils::isEqual([1], [1, 1]));
        $this->assertFalse(Utils::isEqual('1', 1));
        $this->assertFalse(Utils::isEqual(1, true));
        $this->assertFalse(Utils::isEqual(0, null));
    }

    public function testSlicesArrays(): void
    {
        $this->assertEquals([3, 2, 1], Utils::slice([1, 2, 3], null, null, -1));
        $this->assertEquals([1, 3], Utils::slice([1, 2, 3], null, null, 2));
        $this->assertEquals([2, 3], Utils::slice([1, 2, 3], 1));
    }

    public function testSlicesStrings(): void
    {
        $this->assertEquals('cba', Utils::slice('abc', null, null, -1));
        $this->assertEquals('ac', Utils::slice('abc', null, null, 2));
        $this->assertEquals('bc', Utils::slice('abc', 1));
    }

    public function testSlicesUtf8Strings(): void
    {
        $this->assertSame('é', Utils::slice('éa', 0, 1));
        $this->assertSame('cbaé', Utils::slice('éabc', null, null, -1));
    }

    public function testSlicesArrayAccessCountable(): void
    {
        $this->assertSame([1, 2], Utils::slice(new \ArrayObject([1, 2, 3]), 0, 2));
    }

    public function testRejectsObjectLikeValuesInSlice(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Utils::slice(new \ArrayObject(['foo' => 'bar']), 0, 1);
    }

    public function testRuntimeSlicesArrayAccessCountable(): void
    {
        $runtime = new AstRuntime();

        $this->assertSame([1, 2], $runtime('[0:2]', new \ArrayObject([1, 2, 3])));
    }
}

class _TestClass implements \ArrayAccess
{
    public function offsetExists($offset): bool {}
    #[\ReturnTypeWillChange]
    public function offsetGet($offset) {}
    public function offsetSet($offset, $value): void {}
    public function offsetUnset($offset): void {}
}

class _TestStr
{
    public function __toString(): string
    {
        return '100';
    }
}

class _TestPlainClass
{
}
