<?php

declare(strict_types=1);

namespace League\OpenAPIValidation\PSR7\Validators;

use cebe\openapi\spec\Parameter;
use cebe\openapi\spec\Type;
use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidParameter;
use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidQueryArgs;
use League\OpenAPIValidation\PSR7\Exception\Validation\RequiredParameterMissing;
use League\OpenAPIValidation\PSR7\MessageValidator;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\SpecFinder;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_key_exists;
use function explode;
use function ini_get;
use function parse_str;
use function preg_quote;
use function preg_split;
use function urldecode;

use const PREG_SPLIT_NO_EMPTY;

/**
 * @see https://swagger.io/docs/specification/describing-parameters/
 */
final class QueryArgumentsValidator implements MessageValidator
{
    use ValidationStrategy;

    /** @var SpecFinder */
    private $finder;

    public function __construct(SpecFinder $finder)
    {
        $this->finder = $finder;
    }

    /** {@inheritdoc} */
    public function validate(OperationAddress $addr, MessageInterface $message): void
    {
        if (! $message instanceof RequestInterface) {
            return;
        }

        $specs     = $this->finder->findQuerySpecs($addr);
        $arguments = $this->parseQueryArguments($message, $specs);
        $validator = new ArrayValidator($specs);

        try {
            $validator->validateArray($arguments, $this->detectValidationStrategy($message));
        } catch (RequiredParameterMissing $e) {
            throw InvalidQueryArgs::becauseOfMissingRequiredArgument($e->name(), $addr, $e);
        } catch (InvalidParameter $e) {
            throw InvalidQueryArgs::becauseValueDoesNotMatchSchema($e->name(), $e->value(), $addr, $e);
        }
    }

    /**
     * @param Parameter[] $specs
     *
     * @return mixed[] like [offset => 10]
     */
    private function parseQueryArguments(RequestInterface $message, array $specs): array
    {
        if ($message instanceof ServerRequestInterface) {
            return $message->getQueryParams();
        }

        $query = $message->getUri()->getQuery();
        parse_str($query, $arguments);

        // parse_str keeps only the last plain name and treats brackets as nested keys.
        $exploded = [];
        foreach ($specs as $name => $spec) {
            if (($spec->schema->type ?? null) !== Type::ARRAY || $spec->style === 'deepObject' || ! $spec->explode) {
                continue;
            }

            $exploded[$name] = true;
            unset($arguments[$name]);
        }

        if ($exploded === []) {
            return $arguments;
        }

        // Count all input pairs, including unrelated names, just as parse_str does.
        $limit      = (int) ini_get('max_input_vars');
        $separators = preg_quote((string) ini_get('arg_separator.input'), '/');
        $pairs      = preg_split('/[' . $separators . ']+/', $query, $limit + 1, PREG_SPLIT_NO_EMPTY);
        foreach ($pairs as $index => $pair) {
            if ($index >= $limit) {
                break;
            }

            $parts = explode('=', $pair, 2);
            $name  = urldecode($parts[0]);
            if (! array_key_exists($name, $exploded)) {
                continue;
            }

            $arguments[$name][] = urldecode($parts[1] ?? '');
        }

        return $arguments;
    }
}
