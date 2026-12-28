<?php

namespace OneBit\HalykMarket\Integration\UI\EntitySelector;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\UI\EntitySelector\BaseProvider;
use Bitrix\UI\EntitySelector\Item;
use Bitrix\UI\EntitySelector\Dialog;
use Bitrix\UI\EntitySelector\SearchQuery;
use OneBit\HalykMarket\Utils\Deal as DealUtil;

class DealProvider extends BaseProvider
{
	protected const DEAL_LIMIT = 20;

	public function __construct(array $options = [])
	{
		parent::__construct();
	}

	public function isAvailable(): bool
	{
		return true;
	}

	public function getItems(array $ids) : array
	{
		$items = [];

		// $res = DealUtil::getList([], ['ID' => $ids], false, ['nPageSize' => self::DEAL_LIMIT], ['ID', 'TITLE']);
		// while ($deal = $res->fetch())
		// {
		// 	$items[] = new Item([
		// 		'id' => $deal['ID'],
		// 		'title' => $deal['TITLE'],
		// 		'entityId' => 'onebit-halykmarket-deal'
		// 	]);
		// }

		return $items;
	}

	public function getUnboundItems(string $queryString = '') : array
	{
		Loader::includeModule('crm');

		$orderNumberField = DealUtil::getFieldByCode('ORDER_NUMBER');

		if (!$orderNumberField) return [];

		$items = [];

		$filter = [('='.$orderNumberField['FIELD_NAME']) => false];

		if (!empty($queryString)) $filter['?TITLE'] = $queryString;

		$stageNames = \CCrmDeal::GetStageNames();

		$res = DealUtil::getList([], $filter, false, ['nPageSize' => self::DEAL_LIMIT], ['ID', 'TITLE', 'STAGE_ID']);
		while ($deal = $res->fetch())
		{
			preg_match_all('/\d+/', $deal['TITLE'], $matches);

			$numbers = array_map(fn($num) => (int)$num, $matches[0]);

			$items[] = new Item([
				'id' => $deal['ID'],
				'title' => $deal['TITLE'],
				'entityId' => 'onebit-halykmarket-deal',
				'subtitle' => implode(' ', $numbers),
				'caption' => $stageNames[$deal['STAGE_ID']],
				'link' => '/crm/deal/details/' . $deal['ID'] . '/',
				'linkTitle' => Loc::getMessage('ONEBIT_HALYKMARKET_INTEGRATION_UI_ENTITYSELECTOR_DEALPROVIDER_LINK_TITLE'),
				'searchable' => true,
			]);
		}

		return $items;
	}

	public function getSelectedItems(array $ids) : array
	{
		return $this->getItems($ids);
	}

	public function fillDialog(Dialog $dialog): void
	{
		$dialog->loadPreselectedItems();

		$items = $this->getUnboundItems();

		foreach ($items as $item)
		{
			$dialog->addRecentItem($item);
		}
	}

	public function doSearch(SearchQuery $searchQuery, Dialog $dialog): void
	{
		$searchQuery->setCacheable(false);

		$items = $this->getUnboundItems($searchQuery->getQuery());

		foreach ($items as $item)
		{
			$dialog->addRecentItem($item);
		}
	}
}
