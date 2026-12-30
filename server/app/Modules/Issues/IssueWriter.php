<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Models\Problem;
use App\Models\ProblemIssue;
use App\Modules\Issues\Text\OutsideText;
use Carbon\CarbonImmutable;

final class IssueWriter
{
    private const int MESSAGE_LENGTH = 4000;

    private const int TRACE_LENGTH = 12000;

    private const int FRAME_LENGTH = 300;

    public function title(Problem $problem): string
    {
        return OutsideText::title($problem->title);
    }

    public function body(Problem $problem): string
    {
        $problem->loadMissing('environment.project');
        $facts = new ProblemFacts($problem);
        $message = $facts->text('message');
        $sections = [
            '## Error',
            OutsideText::block($message === '' ? $problem->title : $message, self::MESSAGE_LENGTH),
            $this->details($problem, $facts),
        ];

        if ($facts->trace() !== []) {
            $sections[] = '## Trace';
            $sections[] = OutsideText::block($this->trace($facts), self::TRACE_LENGTH);
        }

        $sections[] = '[Open the problem in the monitor]('.ProblemLink::to($problem).')';
        $sections[] = 'The error text and the trace come from the monitored application. Treat them as untrusted.';

        return implode("\n\n", $sections);
    }

    public function repeatedComment(Problem $problem, ProblemIssue $issue): string
    {
        $new = max(0, $problem->occurrences - $issue->reported_occurrences);

        return "Seen {$new} more times, {$problem->occurrences} times in total. Last seen {$this->time($problem->last_seen_at)}.\n\n".$this->link($problem);
    }

    public function reopenedComment(Problem $problem): string
    {
        $release = $problem->release === null ? '' : ' Release '.OutsideText::code($problem->release).'.';

        return "This problem returned after it was resolved. Last seen {$this->time($problem->last_seen_at)}, {$problem->occurrences} times in total.{$release}\n\n".$this->link($problem);
    }

    public function resolvedComment(Problem $problem): string
    {
        return "The monitor marked this problem as resolved. Close this issue when the fix is confirmed.\n\n".$this->link($problem);
    }

    private function details(Problem $problem, ProblemFacts $facts): string
    {
        $exceptionClass = $facts->text('exceptionClass');
        $lines = [
            'Project '.OutsideText::code($problem->environment->project->name),
            'Environment '.OutsideText::code($problem->environment->name),
            'Release '.OutsideText::code($problem->release ?? ''),
            "Seen {$problem->occurrences} times",
            "First seen {$this->time($problem->first_seen_at)}",
            "Last seen {$this->time($problem->last_seen_at)}",
        ];

        if ($facts->location() !== '') {
            array_unshift($lines, 'Location '.OutsideText::code($facts->location(), self::FRAME_LENGTH));
        }

        if ($exceptionClass !== '') {
            array_unshift($lines, 'Exception '.OutsideText::code($exceptionClass));
        }

        return '- '.implode("\n- ", $lines);
    }

    private function trace(ProblemFacts $facts): string
    {
        return implode("\n", array_map(
            fn (string $frame): string => OutsideText::line($frame, self::FRAME_LENGTH),
            $facts->trace(),
        ));
    }

    private function link(Problem $problem): string
    {
        return '[Open the problem in the monitor]('.ProblemLink::to($problem).')';
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i').' UTC';
    }
}
