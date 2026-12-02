<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Standards\StepDef;
use Inventory\Standards\StepTree;
use Inventory\Standards\TrackDef;
use Inventory\Standards\WhoseMove;

/**
 * Hermetic: the step files in this repo are ones mg's importer will accept.
 * A misnamed or malformed file fails here, before it is deployed and stops
 * every scan.
 */
final class StandardsRealStepFilesTest extends Unit
{
    /**
     * @return array<string, string> every step and track file, by its path under steps/
     */
    private function stepFiles(): array
    {
        $root = dirname(__DIR__, 2) . '/tools/site-standards/steps';
        $files = [];
        $found = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($found as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'md') {
                continue;
            }
            $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }

    public function testTheStepFilesInThisRepoLoad(): void
    {
        $steps = 0;
        $unnamed = [];
        foreach (StepTree::fromFiles($this->stepFiles())->standards as $standard) {
            foreach ($standard->tracks as $track) {
                $steps += count($track->steps);
                foreach ($track->steps as $step) {
                    if ($step->whoseMove === WhoseMove::Agent && $step->model === null) {
                        $unnamed[] = "{$standard->slug}/{$track->slug}/{$step->slug}";
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $steps);
        $this->assertSame([], $unnamed, 'Every agent step names a model, itself or through its track.');
    }

    /**
     * A site's follow-up issue is for "once every other step is done", and
     * /next-mg-step takes the first open step in page order, so the step
     * that reads it has to be the very last one.
     */
    public function testTheFollowUpStepIsTheLastOfTheTemplateStandard(): void
    {
        $last = null;
        foreach (StepTree::fromFiles($this->stepFiles())->standards as $standard) {
            if ($standard->slug !== 'template') {
                continue;
            }
            $tracks = $standard->tracks;
            usort($tracks, static fn (TrackDef $a, TrackDef $b): int => $a->position <=> $b->position);
            $steps = $tracks[count($tracks) - 1]->steps;
            usort($steps, static fn (StepDef $a, StepDef $b): int => $a->position <=> $b->position);
            $last = $tracks[count($tracks) - 1]->slug . '/' . $steps[count($steps) - 1]->slug;
        }

        $this->assertSame('afterwards/follow_up_issue_looked_at', $last);
    }
}
