<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class JsonBodyTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function unreadableBodies(): iterable
    {
        yield 'not JSON' => ['{"firstName": ', 'The body is not JSON: Syntax error'];
        yield 'empty' => ['', 'The body is not JSON: Syntax error'];
        yield 'a list' => ['["Ewa"]', 'The body is not a JSON object'];
        yield 'a string' => ['"Ewa"', 'The body is not a JSON object'];
    }

    #[Test]
    #[DataProvider('unreadableBodies')]
    public function a_body_that_is_not_a_json_object_is_malformed(string $content, string $message): void
    {
        $this->expectExceptionObject(new MalformedRequest($message));

        JsonBody::of(self::request($content));
    }

    #[Test]
    public function an_empty_object_is_a_body(): void
    {
        self::assertNull(JsonBody::of(self::request('{}'))->optionalString('name'));
    }

    #[Test]
    public function a_string_is_read(): void
    {
        $body = JsonBody::of(self::request('{"firstName": "Ewa", "note": null}'));

        self::assertSame('Ewa', $body->string('firstName'));
        self::assertNull($body->optionalString('note'));
        self::assertNull($body->optionalString('lastName'));
    }

    #[Test]
    public function a_required_string_must_be_there(): void
    {
        $this->expectExceptionObject(new MalformedRequest('lastName is required'));

        JsonBody::of(self::request('{"firstName": "Ewa"}'))->string('lastName');
    }

    #[Test]
    public function a_string_must_be_a_string(): void
    {
        $this->expectExceptionObject(new MalformedRequest('firstName must be a string'));

        JsonBody::of(self::request('{"firstName": 7}'))->optionalString('firstName');
    }

    #[Test]
    public function a_required_list_of_strings_may_be_empty_and_must_be_there(): void
    {
        self::assertSame([], JsonBody::of(self::request('{"permissions": []}'))->requiredStrings('permissions'));
        self::assertSame(['party.view'], JsonBody::of(self::request('{"permissions": ["party.view"]}'))->requiredStrings('permissions'));

        $this->expectException(MalformedRequest::class);
        $this->expectExceptionMessage('permissions is required');
        JsonBody::of(self::request('{}'))->requiredStrings('permissions');
    }

    #[Test]
    public function a_list_of_strings_is_read_and_empty_when_missing(): void
    {
        $body = JsonBody::of(self::request('{"roles": ["client", "active"]}'));

        self::assertSame(['client', 'active'], $body->strings('roles'));
        self::assertSame([], $body->strings('tags'));
    }

    #[Test]
    public function each_item_of_a_list_of_strings_must_be_a_string(): void
    {
        $this->expectExceptionObject(new MalformedRequest('roles[1] must be a string'));

        JsonBody::of(self::request('{"roles": ["client", 1]}'))->strings('roles');
    }

    #[Test]
    public function a_list_must_be_a_list(): void
    {
        $this->expectExceptionObject(new MalformedRequest('roles must be a list'));

        JsonBody::of(self::request('{"roles": {"main": "client"}}'))->strings('roles');
    }

    #[Test]
    public function a_whole_number_is_read_with_its_place_in_the_body(): void
    {
        $body = JsonBody::of(self::request('{"scope": {"rank": 3, "days": [1, 5]}}'))->object('scope');

        self::assertSame(3, $body->int('rank'));
        self::assertSame([1, 5], $body->ints('days'));
        self::assertSame([], $body->ints('hours'));
    }

    #[Test]
    public function a_required_whole_number_must_be_there(): void
    {
        $this->expectExceptionObject(new MalformedRequest('scope.rank is required'));

        JsonBody::of(self::request('{"scope": {}}'))->object('scope')->int('rank');
    }

    /** @return iterable<string, array{string}> */
    public static function notWholeNumbers(): iterable
    {
        yield 'a fraction' => ['2.5'];
        yield 'a string' => ['"3"'];
        yield 'a boolean' => ['true'];
    }

    #[Test]
    #[DataProvider('notWholeNumbers')]
    public function a_whole_number_must_be_a_whole_number(string $value): void
    {
        $this->expectExceptionObject(new MalformedRequest('rank must be a whole number'));

        JsonBody::of(self::request(\sprintf('{"rank": %s}', $value)))->int('rank');
    }

    #[Test]
    #[DataProvider('notWholeNumbers')]
    public function each_item_of_a_list_of_whole_numbers_must_be_a_whole_number(string $value): void
    {
        $this->expectExceptionObject(new MalformedRequest('days[1] must be a whole number'));

        JsonBody::of(self::request(\sprintf('{"days": [1, %s]}', $value)))->ints('days');
    }

    #[Test]
    public function objects_are_read_with_their_place_in_the_body(): void
    {
        $identifiers = JsonBody::of(self::request('{"registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}, {"type": "VAT"}]}'))->objects('registeredIdentifiers');

        self::assertCount(2, $identifiers);
        self::assertSame('PESEL', $identifiers[0]->string('type'));
        self::assertSame('44051401359', $identifiers[0]->string('value'));
        $this->expectExceptionObject(new MalformedRequest('registeredIdentifiers[1].value is required'));
        $identifiers[1]->string('value');
    }

    /** @return iterable<string, array{string}> */
    public static function itemsThatAreNotObjects(): iterable
    {
        yield 'a string' => ['"PESEL"'];
        yield 'a list' => ['["PESEL", "44051401359"]'];
    }

    #[Test]
    #[DataProvider('itemsThatAreNotObjects')]
    public function each_item_of_a_list_of_objects_must_be_an_object(string $item): void
    {
        $this->expectExceptionObject(new MalformedRequest('registeredIdentifiers[0] must be an object'));

        JsonBody::of(self::request(\sprintf('{"registeredIdentifiers": [%s]}', $item)))->objects('registeredIdentifiers');
    }

    #[Test]
    public function an_object_is_read_with_its_place_in_the_body(): void
    {
        $details = JsonBody::of(self::request('{"details": {"email": "jan@example.com"}}'))->object('details');

        self::assertSame('jan@example.com', $details->string('email'));
        $this->expectExceptionObject(new MalformedRequest('details.street is required'));
        $details->string('street');
    }

    #[Test]
    public function a_required_object_must_be_there(): void
    {
        $this->expectExceptionObject(new MalformedRequest('details is required'));

        JsonBody::of(self::request('{}'))->object('details');
    }

    #[Test]
    #[DataProvider('itemsThatAreNotObjects')]
    public function an_object_must_be_an_object(string $value): void
    {
        $this->expectExceptionObject(new MalformedRequest('details must be an object'));

        JsonBody::of(self::request(\sprintf('{"details": %s}', $value)))->object('details');
    }

    #[Test]
    public function an_empty_object_is_an_object(): void
    {
        $identifiers = JsonBody::of(self::request('{"registeredIdentifiers": [{}]}'))->objects('registeredIdentifiers');

        self::assertCount(1, $identifiers);
        self::assertNull($identifiers[0]->optionalString('type'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function moments(): iterable
    {
        yield 'with microseconds' => ['2026-12-01T11:00:00.250000+01:00', '2026-12-01T10:00:00.250000+00:00'];
        yield 'without' => ['2026-12-01T11:00:00+01:00', '2026-12-01T10:00:00.000000+00:00'];
        yield 'in UTC' => ['2026-12-01T10:00:00Z', '2026-12-01T10:00:00.000000+00:00'];
    }

    #[Test]
    #[DataProvider('moments')]
    public function a_moment_enters_in_utc(string $sent, string $read): void
    {
        $moment = JsonBody::of(self::request(json_encode(['validFrom' => $sent], \JSON_THROW_ON_ERROR)))->optionalMoment('validFrom');

        self::assertNotNull($moment);
        self::assertSame($read, $moment->format(HttpApi::MOMENT_FORMAT));
        self::assertSame('UTC', $moment->getTimezone()->getName());
    }

    #[Test]
    public function a_missing_moment_is_null(): void
    {
        self::assertNull(JsonBody::of(self::request('{}'))->optionalMoment('validFrom'));
    }

    /** @return iterable<string, array{string}> */
    public static function momentsThatDoNotExist(): iterable
    {
        yield 'the 30th of February, 25:61' => ['2026-02-30T25:61:00.000000+02:00'];
        yield 'the 30th of February' => ['2026-02-30T10:00:00+00:00'];
        yield 'the 13th month' => ['2026-13-01T10:00:00+00:00'];
    }

    #[Test]
    #[DataProvider('momentsThatDoNotExist')]
    public function a_moment_that_does_not_exist_is_not_rolled_over(string $moment): void
    {
        $this->expectExceptionObject(new MalformedRequest('validFrom must be a moment with its offset, for example 2026-12-01T10:00:00+00:00'));

        JsonBody::of(self::request(json_encode(['validFrom' => $moment], \JSON_THROW_ON_ERROR)))->optionalMoment('validFrom');
    }

    #[Test]
    public function a_moment_needs_its_offset(): void
    {
        $this->expectExceptionObject(new MalformedRequest('validFrom must be a moment with its offset, for example 2026-12-01T10:00:00+00:00'));

        JsonBody::of(self::request('{"validFrom": "2026-12-01T10:00:00"}'))->optionalMoment('validFrom');
    }

    private static function request(string $content): Request
    {
        return Request::create('/', 'POST', content: $content);
    }
}
