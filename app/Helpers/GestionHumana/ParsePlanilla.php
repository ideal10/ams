<?php

namespace App\Helpers\GestionHumana;

use App\Models\GestionHumana\RawPlanilla;

class ParsePlanilla
{
    protected string $path;
    protected RawPlanilla $rawPlanilla;

    // Data to be extracted from the file.
    protected array $data = [];

    /**
     * @throws \Exception
     */
    public function __construct(string $path, RawPlanilla $rawPlanilla)
    {
        $this->path = $path;
        $this->rawPlanilla = $rawPlanilla;

        (new ($this->rawPlanilla->operador->parser())($path, $this->rawPlanilla))->parse($path);
    }

    public function save_to_table()
    {
        // Save the extracted data to the table.
        $this->rawPlanilla->hum_operadores_planillas_dets()->createMany($this->data);
    }
}
