<?php

declare(strict_types=1);

namespace SchemaDrift\Reader;

use SchemaDrift\Schema\Schema;

interface SchemaReader
{
    /** @return list<string> */
    public function listSchemas(string $likePattern): array;

    public function read(string $schemaName): Schema;
}
