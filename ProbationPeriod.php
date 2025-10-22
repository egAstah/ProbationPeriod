<?php

namespace FCB\Bizproc\ProbationPeriod;

use \Bitrix\Intranet;

\Bitrix\Main\Loader::includeModule("intranet");
\Bitrix\Main\Loader::includeModule('bizproc');
\Bitrix\Main\Loader::includeModule('crm');

class ProbationPeriod
{

    /**
     * @var int[]
     */
    public static $observers = [174, 5545, 47840];
    /**
     * @var int
     * ID смарт процесса "Испытательный срок"
     */
    public static $smartProcessId = 1112;
    /**
     * @var int
     * ID шаблона бизнес процесса "Уведомление если встреча не проведена"
     */
    public static $bpNotifyMeet = 2965;
    /**
     * @var int
     * ID шаблона бизнес процесса "Уведомления за неделю до даты"
     */
    public static $bpNotifyDate = 2966;

    /**
     * @param $str
     * @param array $arr
     * @return bool
     */
    public static function searchWords($str, array $arr)
    {
        $lowStr = mb_strtolower($str);
        foreach ($arr as $a) {
            if (stripos($lowStr, $a) !== false) return true;
        }
        return false;
    }

    /**
     * @param $arFields
     * @return void
     * Добавление нового пользователя, создание элемента смарт-процесса
     */
    public static function probationPeriodStartHandler(&$arFields)
    {
        $duplicate = false;
        if (isset($arFields['GROUP_ID'][0])) {
            if (!in_array(40, $arFields['GROUP_ID'])) {
                $arManagers = \CIntranetUtils::GetDepartmentManager($arFields['UF_DEPARTMENT'], false, false);

                $managerID = '';
                foreach ($arManagers as $item) {
                    $managerID = $item['ID'];
                }

                $arResult = [
                    'TITLE' => 'Начало испытательного срока ' . $arFields['LAST_NAME'] . ' ' . $arFields['NAME'],
                    'UF_CRM_UF_USER' => $arFields['ID'],
                    'UF_CRM_UF_DATE_START_WORK' => date('d.m.Y'),
                    'UF_CRM_UF_DATE_FIRST_MONTH' => date('d.m.Y', strtotime('+1 month')),
                    'UF_CRM_UF_DATE_SECOND_MONTH' => date('d.m.Y', strtotime('+2 month')),
                    'UF_CRM_UF_DATE_THIRD_MONTH' => date('d.m.Y', strtotime('+3 month')),
                    'UF_CRM_UF_POSTE' => $arFields['WORK_POSITION'],
                    'ASSIGNED_BY_ID' => $managerID
                ];

                $arWord = ['руководитель', 'директор', 'управляющий офисом', 'роп'];

                if (self::searchWords($arFields['WORK_POSITION'], $arWord)) {
                    $arResult['OBSERVERS'] = self::$observers;
                }

                if ($arFields['WORK_POSITION'] == 'РОП' || $arFields['WORK_POSITION'] == 'Управляющий офисом') {
                    $arResult['OBSERVERS'] = self::$observers;
                }

                $factory = \Bitrix\Crm\Service\Container::getInstance()->getFactory(self::$smartProcessId);

                $items = $factory->getItems([
                    'filter' => [
                        'TITLE' => 'Начало испытательного срока ' . $arFields['LAST_NAME'] . ' ' . $arFields['NAME']
                    ]
                ]);

                foreach ($items as $item){
                    if($item->getData()['ID']) $duplicate = true;
                }

                if(!$duplicate){
                    $addItem = $factory->createItem($arResult);
                    $operation = $factory->getAddOperation($addItem)
                        ->disableCheckAccess()
                        ->disableCheckFields();
                    $res = $operation->launch();
                }
            }
        }
    }

    /**
     * @return string
     * Уведомление за неделю до даты окончания месяца испытательного срока
     */
    public static function sendNotifyManagers()
    {
        $factory = \Bitrix\Crm\Service\Container::getInstance()->getFactory(self::$smartProcessId);

        $firstDate = date('d.m.Y', strtotime('+7 day'));
        $secondDate = date('d.m.Y', strtotime($firstDate . ' +1 month'));
        $thirdDate = date('d.m.Y', strtotime($secondDate . ' +1 month'));

        $itemsFirst = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_FIRST_MONTH' => $firstDate
            ]
        ]);

        foreach ($itemsFirst as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyDate);
        }

        $itemsSecond = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_SECOND_MONTH' => $secondDate
            ]
        ]);

        foreach ($itemsSecond as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyDate);
        }

        $itemsThird = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_THIRD_MONTH' => $thirdDate
            ]
        ]);

        foreach ($itemsThird as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyDate);
        }

        return 'ProbationPeriod::sendNotifyManagers();';
    }

    /**
     * @return string
     * Уведомление если встреча по окончанию месяца не проведена
     */
    public static function sendNotifyDirectors()
    {
        $factory = \Bitrix\Crm\Service\Container::getInstance()->getFactory(self::$smartProcessId);

        $firstDate = date('d.m.Y', strtotime('-1 day'));
        $secondDate = date('d.m.Y', strtotime($firstDate . ' +1 month'));
        $thirdDate = date('d.m.Y', strtotime($secondDate . ' +1 month'));

        $itemsFirst = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_FIRST_MONTH' => $firstDate,
                'UF_CRM_UF_DATE_MEETING_1' => '',
                'UF_CRM_UF_MEET_BOOL_1' => 0
            ]
        ]);

        foreach ($itemsFirst as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyMeet);
        }

        $itemsSecond = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_SECOND_MONTH' => $secondDate,
                'UF_CRM_UF_DATE_MEETING_2' => '',
                'UF_CRM_UF_MEET_BOOL_2' => 0
            ]
        ]);

        foreach ($itemsSecond as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyMeet);
        }

        $itemsThird = $factory->getItems([
            'filter' => [
                'UF_CRM_UF_DATE_THIRD_MONTH' => $thirdDate,
                'UF_CRM_UF_DATE_MEETING_3' => '',
                'UF_CRM_UF_MEET_BOOL_3' => 0
            ]
        ]);

        foreach ($itemsThird as $item) {
            self::startNotifyBP($item->getData()['ID'], self::$bpNotifyMeet);
        }

        return 'ProbationPeriod::sendNotifyDirectors();';
    }

    /**
     * @param $ID
     * @param $templateID
     * @return void
     */
    public static function startNotifyBP($ID, $templateID)
    {
        $arErrorsTmp = array();
        $documentId = array("crm", "Bitrix\Crm\Integration\BizProc\Document\Dynamic", "DYNAMIC_1112_{$ID}");

        $wfId = CBPDocument::StartWorkflow(
            $templateID,
            $documentId,
            array(),
            $arErrorsTmp
        );
    }
}