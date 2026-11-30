<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Input\PasswordField;

/**
 * Hermetic unit tests for \Input\PasswordField, which reads a password a
 * form posted either as typed or, from a browser running send-as-hex.js, as
 * the hex of its UTF-8 bytes under `<name>_hex`.
 */
class PasswordFieldTest extends Unit
{
    /** The shape DreamHost's firewall refused: rule 933180 reads it as PHP. */
    private const string REFUSED_SHAPE = 'kV$abc123(x;y)Z"\'<>&%+ =\\';

    public function testReadsThePlainFieldWhenNoHexWasSent(): void
    {
        $this->assertSame('correct horse', PasswordField::read(['pass' => 'correct horse'], 'pass'));
    }

    public function testReadsTheHexFieldByteForByte(): void
    {
        $post = ['pass_hex' => bin2hex(self::REFUSED_SHAPE)];

        $this->assertSame(self::REFUSED_SHAPE, PasswordField::read($post, 'pass'));
    }

    public function testHexCarriesAnyUtf8(): void
    {
        $password = "pässwörd 密码 🔑 with spaces ";

        $this->assertSame($password, PasswordField::read(['pass_hex' => bin2hex($password)], 'pass'));
    }

    public function testUpperCaseHexIsReadToo(): void
    {
        $this->assertSame('Ab(', PasswordField::read(['pass_hex' => strtoupper(bin2hex('Ab('))], 'pass'));
    }

    public function testHexWinsOverThePlainField(): void
    {
        $post = ['pass' => 'plain', 'pass_hex' => bin2hex('from hex')];

        $this->assertSame('from hex', PasswordField::read($post, 'pass'));
    }

    /**
     * No marker inside the value says "this is hex", so a password that
     * happens to be hex digits is never decoded.
     */
    public function testAPlainPasswordThatLooksLikeHexIsLeftAlone(): void
    {
        $this->assertSame('deadbeefdeadbeef', PasswordField::read(['pass' => 'deadbeefdeadbeef'], 'pass'));
    }

    /**
     * A hex field that is there but unreadable is an empty password, never a
     * fall back to the plain field.
     *
     * @dataProvider unreadableHex
     */
    public function testUnreadableHexIsAnEmptyPassword(mixed $hex): void
    {
        $this->assertSame('', PasswordField::read(['pass' => 'plain', 'pass_hex' => $hex], 'pass'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unreadableHex(): array
    {
        return [
            'odd length' => ['abc'],
            'not hex digits' => ['zz'],
            'a space inside' => ['61 62'],
            'a trailing newline' => ["6162\n"],
            'empty' => [''],
            'an array' => [['6162']],
        ];
    }

    public function testMissingFieldIsAnEmptyPassword(): void
    {
        $this->assertSame('', PasswordField::read([], 'pass'));
        $this->assertSame('', PasswordField::read(null, 'pass'));
        $this->assertSame('', PasswordField::read(['pass' => ['a']], 'pass'));
    }

    public function testEachFieldIsReadUnderItsOwnName(): void
    {
        $post = [
            'current_password' => 'old one',
            'new_password_hex' => bin2hex('new $one('),
        ];

        $this->assertSame('old one', PasswordField::read($post, 'current_password'));
        $this->assertSame('new $one(', PasswordField::read($post, 'new_password'));
        $this->assertSame('', PasswordField::read($post, 'confirm_password'));
    }
}
