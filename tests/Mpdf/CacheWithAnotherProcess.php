<?php

namespace Mpdf;

/**
 * Changes a file after clearOld() has found it, and before it deletes it.
 */
class CacheWithAnotherProcess extends Cache
{
	public $anotherProcess;

	public function isDotFile(\DirectoryIterator $item)
	{
		call_user_func($this->anotherProcess, $item->getPathname());

		return parent::isDotFile($item);
	}
}
