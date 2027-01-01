<?php

namespace Tests\Admin\Console\Command\DataExport;

use Nails\Admin\Console\Command\DataExport\Process;
use Nails\Admin\Factory\Email\DataExport\Fail;
use Nails\Admin\Factory\Email\DataExport\Success;
use Nails\Admin\Model\Export;
use Nails\Admin\Service\DataExport;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\NullOutput;

class ProcessTest extends TestCase
{
    #[TestWith([null])]
    #[TestWith(['null'])]
    #[TestWith(['{invalid'])]
    public function testInvalidOptionsFailTheGroupAndDoNotBlockTheNextExport(?string $sOptions): void
    {
        $oModel   = $this->createMock(Export::class);
        $oService = $this->createMock(DataExport::class);
        $oSuccess = $this->createMock(Success::class);
        $oFail    = $this->createMock(Fail::class);

        $aRequests = [
            (object) ['id' => 1, 'user_id' => 10, 'source' => 'users', 'format' => 'csv', 'options' => $sOptions],
            (object) ['id' => 2, 'user_id' => 20, 'source' => 'users', 'format' => 'csv', 'options' => $sOptions],
            (object) ['id' => 3, 'user_id' => 30, 'source' => 'users', 'format' => 'csv', 'options' => '{}'],
        ];

        $oModel->method('getAll')->willReturn($aRequests);
        $oService->expects($this->once())->method('export')->with('users', 'csv', [])->willReturn(42);
        $oModel->expects($this->once())->method('setBatchDownloadId')->with([3], 42);

        $oFail->method('data')->willReturnSelf();
        $oFail->method('to')->willReturnSelf();
        $oFail->expects($this->exactly(2))->method('send')->willThrowException(new \Error('Mail unavailable'));

        $oSuccess->method('data')->willReturnSelf();
        $oSuccess->method('to')->willReturnSelf();
        $oSuccess->expects($this->once())->method('send')->willThrowException(new \Error('Mail unavailable'));

        $aUpdates = $this->processPending($oModel, $oService, $oSuccess, $oFail);

        $this->assertCount(3, $aUpdates);
        $this->assertSame([$aRequests, Export::STATUS_RUNNING, ''], $aUpdates[0]);
        $this->assertSame([1, 2], $aUpdates[1][0]);
        $this->assertSame(Export::STATUS_FAILED, $aUpdates[1][1]);
        $this->assertSame('Invalid export options. Expected a JSON object or array.', $aUpdates[1][2]);
        $this->assertSame([[3], Export::STATUS_COMPLETE, ''], $aUpdates[2]);
    }

    // --------------------------------------------------------------------------

    public function testDownloadUpdateErrorIsRecordedAndSentToTheRecipient(): void
    {
        $oModel   = $this->createMock(Export::class);
        $oService = $this->createStub(DataExport::class);
        $oFail    = $this->createMock(Fail::class);

        $oModel->method('getAll')->willReturn([
            (object) ['id' => 1, 'user_id' => 10, 'source' => 'users', 'format' => 'csv', 'options' => '{}'],
        ]);
        $oService->method('export')->willReturn(42);
        $oModel
            ->expects($this->once())
            ->method('setBatchDownloadId')
            ->with([1], 42)
            ->willThrowException(new \TypeError('Update failed'));

        $oFail->expects($this->once())->method('data')->with('error', 'Update failed')->willReturnSelf();
        $oFail->expects($this->once())->method('to')->with(10)->willReturnSelf();
        $oFail->expects($this->once())->method('send')->willReturnSelf();

        $aUpdates = $this->processPending($oModel, $oService, $this->createStub(Success::class), $oFail);

        $this->assertCount(2, $aUpdates);
        $this->assertSame([[1], Export::STATUS_FAILED, 'Update failed'], $aUpdates[1]);
    }

    // --------------------------------------------------------------------------

    private function processPending(
        Export&MockObject $oModel,
        DataExport $oService,
        Success $oSuccess,
        Fail $oFail
    ): array {
        $aUpdates = [];
        $oModel->method('setBatchStatus')->willReturnCallback(
            function (array $aIds, string $sStatus, string $sError = '') use (&$aUpdates): void {
                $aUpdates[] = [$aIds, $sStatus, $sError];
            }
        );

        $oCommand = new class ($oSuccess, $oFail) extends Process {
            public function __construct(private Success $oSuccess, private Fail $oFail)
            {
                parent::__construct();
                $this->oOutput = new NullOutput();
            }

            public function processPending(Export $oModel, DataExport $oService): self
            {
                return parent::processPending($oModel, $oService);
            }

            protected function notificationEmails(): array
            {
                return [$this->oSuccess, $this->oFail];
            }
        };

        $oCommand->processPending($oModel, $oService);

        return $aUpdates;
    }
}
