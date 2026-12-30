<?php

namespace Tests\Admin\Controller;

use Nails\Admin\Controller\DefaultController;
use Nails\Common\Factory\Database\Transaction;
use Nails\Common\Factory\Locale;
use Nails\Common\Factory\Locale\Language;
use Nails\Common\Model\Base;
use Nails\Common\Resource\Entity;
use Nails\Common\Service\Database;
use Nails\Common\Service\UserFeedback;
use Nails\Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tests\Admin\Stub\DeleteController;
use Tests\Admin\Stub\LocalisedModel;

class DefaultControllerTest extends TestCase
{
    public static function removals(): iterable
    {
        foreach (['localised' => true, 'ordinary' => false] as $sModel => $bLocalised) {
            $sRestore = 'https://example.test/items/restore/7' . ($bLocalised ? '/fr' : '');

            yield "failed $sModel delete" => [
                'delete', $bLocalised, false, DefaultController::DELETE_ERROR_MESSAGE . ' In use.',
            ];
            yield "failed $sModel destroy" => [
                'destroy', $bLocalised, false, DefaultController::DESTROY_ERROR_MESSAGE . ' In use.',
            ];
            yield "successful $sModel delete" => [
                'delete', $bLocalised, true,
                DefaultController::DELETE_SUCCESS_MESSAGE . ' <a href="' . $sRestore . '">Restore?</a>',
            ];
            yield "successful $sModel destroy" => [
                'destroy', $bLocalised, true, DefaultController::DESTROY_SUCCESS_MESSAGE,
            ];
        }
    }

    // --------------------------------------------------------------------------

    #[DataProvider('removals')]
    public function test_only_successful_removals_are_logged_and_committed(
        string $sAction,
        bool $bLocalised,
        bool $bResult,
        string $sMessage
    ): void {
        $oItem  = new Entity(['id' => 7, 'locale' => new Locale(new Language('fr'))]);
        $oModel = $this->createMock($bLocalised ? LocalisedModel::class : Base::class);
        $oModel
            ->expects($this->once())
            ->method($sAction)
            ->with(...($bLocalised ? [$oItem->id, $oItem->locale] : [$oItem->id]))
            ->willReturn($bResult);
        $oModel->method('lastError')->willReturn('In use.');
        $oModel->method('isDestructiveDelete')->willReturn(false);

        $oTransaction = $this->createMock(Transaction::class);
        $oTransaction->expects($this->once())->method('start');
        $oTransaction->expects($bResult ? $this->once() : $this->never())->method('commit');
        $oTransaction->expects($bResult ? $this->never() : $this->once())->method('rollback');
        $oDb = $this->createStub(Database::class);
        $oDb->method('transaction')->willReturn($oTransaction);

        $oFeedback = $this->createMock(UserFeedback::class);
        $oFeedback->expects($this->once())->method($bResult ? 'success' : 'error')->with($sMessage);
        $oFeedback->expects($this->never())->method($bResult ? 'error' : 'success');

        $oController = $this->getMockBuilder(DeleteController::class)
            ->setConstructorArgs([$oFeedback])
            ->onlyMethods(['getItem', 'addToChangeLog', 'returnToIndex'])
            ->getMock();
        $oController->method('getItem')->willReturn($oItem);
        $oController->expects($this->once())->method('returnToIndex');
        $oController
            ->expects($bResult ? $this->once() : $this->never())
            ->method('addToChangeLog')
            ->with(strtoupper($sAction), $oItem);

        // Supply the database and model without starting the application.
        $oLoadedItems = new ReflectionProperty(Factory::class, 'aLoadedItems');
        $aOriginal    = $oLoadedItems->getValue();
        $aItems       = $aOriginal;

        $aItems[Factory::TYPE_SERVICE]['::Database'] = $oDb;
        $aItems[Factory::TYPE_MODEL]['app::Item']    = $oModel;
        $oLoadedItems->setValue(null, $aItems);

        try {
            $oController->{$sAction}();
        } finally {
            $oLoadedItems->setValue(null, $aOriginal);
        }
    }
}
