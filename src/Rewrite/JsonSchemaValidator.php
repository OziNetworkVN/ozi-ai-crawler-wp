<?php

declare(strict_types=1);

namespace OziCrawler\Rewrite;

use Opis\JsonSchema\Validator;
use OziCrawler\Support\Json;

class JsonSchemaValidator
{
    public function validate(string $json, string $schema): bool|array
    {
        $data = Json::decode($json, false);
        $schemaData = Json::decode($schema, false);

        $validator = new Validator();
        $result = $validator->validate($data, $schemaData);

        if ($result->isValid()) {
            return true;
        }

        $errors = [];
        foreach ($result->error()->subErrors() as $error) {
            $errors[] = $error->message();
        }
        
        return $errors ?: [$result->error()->message()];
    }
}
