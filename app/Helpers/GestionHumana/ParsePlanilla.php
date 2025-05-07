<?php

namespace App\Helpers\GestionHumana;

use App\Models\GestionHumana\RawPlanilla;

class ParsePlanilla
{
    // Data to be extracted from the file.
    protected array $data = [];

    public function __construct(
        protected string $path, protected RawPlanilla $rawPlanilla
    ) {}

    public function resolveAndParse()
    {
        $resolvedParser = new ($this->rawPlanilla->operador->parser())($this->path, $this->rawPlanilla);
        $resolvedParser->parse();
    }

    protected function saveToTable()
    {
        dd($this->data);
        // Save the extracted data to the table.
        $this->rawPlanilla->hum_operadores_planillas_dets()->createMany($this->data);
    }
}
