<?php

namespace App\Private\Helpers\HumanResources;

use App\Private\Models\HumanResources\PayrollSheet;

class PayrollSheetFileParser
{
    protected array $data = [];

    public function __construct(
        protected string $path,
        protected PayrollSheet $payrollSheet
    ) {}

    public function resolveAndParse(): void
    {
        $parser = new ($this->payrollSheet->operador->parser())($this->path, $this->payrollSheet);
        $parser->parse();
    }

    protected function saveToTable(): void
    {
        $this->payrollSheet->entries()->createMany($this->data);
    }
}
