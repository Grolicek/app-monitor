<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

trait PrintsDiagnoses
{
    /**
     * @param  iterable<Diagnosis>  $diagnoses
     */
    private function printDiagnoses(iterable $diagnoses): bool
    {
        $isGood = true;

        foreach ($diagnoses as $diagnosis) {
            $isGood = $isGood && ($diagnosis->isGood || ! $diagnosis->isRequired);
            $this->components->twoColumnDetail($diagnosis->subject, $diagnosis->isGood ? '<fg=green>OK</>' : '<fg=red>PROBLEM</>');
            $this->line("  {$diagnosis->explanation}");
        }

        $this->newLine();

        return $isGood;
    }
}
