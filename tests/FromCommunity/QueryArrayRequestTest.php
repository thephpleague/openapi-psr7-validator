<?php

declare(strict_types=1);

namespace League\OpenAPIValidation\Tests\FromCommunity;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\ServerRequest;
use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidQueryArgs;
use League\OpenAPIValidation\PSR7\RequestValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\TestCase;

final class QueryArrayRequestTest extends TestCase
{
    /** @return string[][] */
    public function validQueries(): array
    {
        $integers = 'schema: {type: array, items: {type: integer}, enum: [[3, 4, 5]]}';

        return [
            'default form' => ['id=3&id=4&id=5', $integers],
            'single item' => ['id=3', 'schema: {type: array, items: {type: integer}, enum: [[3]]}'],
            'explicit explode' => ['id=3&other=x&%69d=4&id=5', 'style: form, explode: true, ' . $integers],
            'decoded once' => [
                'id=a%26b%3Dc&id=d=e&id=a+b%2Bc&id=%2526&id=&id',
                "schema: {type: array, items: {type: string}, enum: [['a&b=c', 'd=e', 'a b+c', '%26', '', '']]}",
            ],
            'scalar' => ['id=first&id=last', 'schema: {type: string, enum: [last]}'],
            'comma' => ['id=3,4,5', 'explode: false, ' . $integers],
            'space' => ['id=3+4+5', 'style: spaceDelimited, explode: false, ' . $integers],
            'pipe' => ['id=3%7C4%7C5', 'style: pipeDelimited, explode: false, ' . $integers],
            'deep array' => ['id[]=3&id[]=4', 'style: deepObject, schema: {type: array, items: {type: integer}, enum: [[3, 4]]}'],
            'deep object' => [
                'id[before]=1',
                'style: deepObject, explode: true, schema: {type: object, required: [before], properties: {before: {type: integer}}}',
            ],
        ];
    }

    /** @dataProvider validQueries */
    public function testValidatesQueryAccordingToParameter(string $query, string $parameter): void
    {
        $address = $this->validator($parameter)->validate(new Request('GET', '/users?' . $query));
        self::assertSame('/users', $address->path());
    }

    /**
     * @testWith ["id=bad&id=4&id=5"]
     *           ["id[]=3&id[]=4"]
     *           ["other=a%26id%3D3%26id%3D4"]
     */
    public function testRejectsInvalidOrMissingExplodedArray(string $query): void
    {
        $validator = $this->validator('schema: {type: array, items: {type: integer}}');
        $this->expectException(InvalidQueryArgs::class);
        $validator->validate(new Request('GET', '/users?' . $query));
    }

    public function testUsesServerQueryParamsInsteadOfUri(): void
    {
        $request   = (new ServerRequest('GET', '/users?id=bad'))->withQueryParams(['id' => ['3', '4']]);
        $validator = $this->validator('schema: {type: array, items: {type: integer}, enum: [[3, 4]]}');
        self::assertSame('/users', $validator->validate($request)->path());
    }

    private function validator(string $parameter): RequestValidator
    {
        $yaml = <<<YAML
openapi: 3.0.0
info: {title: Users, version: '1.0'}
paths:
  /users:
    get:
      parameters:
        - {in: query, name: id, required: true, {$parameter}}
      responses:
        '200': {description: A list of users}
YAML;

        return (new ValidatorBuilder())->fromYaml($yaml)->getRequestValidator();
    }
}
