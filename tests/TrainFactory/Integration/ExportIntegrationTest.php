<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Integration;

use App\Datapipeline\Service\ExportSessionService;
use App\Entity\{Activity, Block, User};
use App\Repository\SessionRepository;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use PhpOffice\PhpSpreadsheet\IOFactory;

final class ExportIntegrationTest extends DatabaseTestCase
{
    public function testExportProducesReadableWorkbook(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $a = Fixtures::exercise('A', $user);
        $b = Fixtures::exercise('B', $user);
        $activity = (new Activity())->setName('Situation')->setDuration('5')->setUser($user)->addExercise($a, 1)->addExercise($b, 0);
        $block = (new Block())->setName('Corps')->setDescription('Technique')->setUser($user)->addActivity($activity);
        $block->setTotalDuration();
        $session = Fixtures::session($user)->addBlock($block);
        $session->setTotalDuration();
        $this->persist($a, $b, $activity, $block, $session);

        $path = tempnam(sys_get_temp_dir(), 'tf_test_');
        self::assertNotFalse($path);
        $spreadsheet = null;
        try {
            $export = new ExportSessionService('test_export', $session->getId(), [['id' => $session->getId()]], true,
                self::getContainer()->get(SessionRepository::class), ['exportFilePath' => $path]);
            $report = $export->run();
            self::assertTrue($report->success);
            clearstatcache(true, $path);
            self::assertGreaterThan(0, filesize($path));
            $spreadsheet = IOFactory::createReader('Xlsx')->load($path);
            self::assertSame(1, $spreadsheet->getSheetCount());
            $sheet = $spreadsheet->getActiveSheet();
            self::assertSame('THEME', $sheet->getCell('A1')->getValue());
            self::assertStringContainsString('5 min', (string) $sheet->getCell('F1')->getValue());
        } finally {
            $spreadsheet?->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
