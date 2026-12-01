<?php

declare(strict_types=1);

namespace Sloyka\Http;

use Sloyka\Http\Errors\InputError;
use Sloyka\Http\Transport\RequestValues;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

final class Request extends RequestValues
{
    public function __construct(private readonly SymfonyRequest $request)
    {
        parent::__construct($this->body(...));
    }

    public function native(): SymfonyRequest
    {
        return $this->request;
    }

    public function query(): RequestValues
    {
        return new RequestValues($this->request->query->all());
    }

    public function attributes(): RequestValues
    {
        return new RequestValues($this->request->attributes->all());
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(): array
    {
        $content = $this->request->getContent();
        $form = $this->request->request->all();
        $mediaType = strtolower(trim(explode(';', $this->request->headers->get('Content-Type') ?? '', 2)[0]));

        if ($mediaType === 'application/json') {
            if (!str_starts_with(ltrim($content), '{')) {
                throw new InputError('Expected a JSON object in the request body.');
            }
            try {
                $values = json_decode($content, true, flags: JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new InputError('Invalid JSON request body.', previous: $error);
            }

            return is_array($values) ? $values : throw new InputError('Expected a JSON object in the request body.');
        }
        if (in_array($mediaType, ['application/x-www-form-urlencoded', 'multipart/form-data'], true)) {
            return $form;
        }
        if ($content === '' && $form === []) {
            return [];
        }

        throw new UnsupportedMediaTypeHttpException();
    }
}
