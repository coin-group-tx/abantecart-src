<?php
if (! defined ( 'DIR_CORE' )) {
header ( 'Location: static_pages/' );
}

//delete menu item
$menu = new AMenu ( "admin" );
$menu->deleteMenuItem ("promotion");

/**
 * @var AController $this
 */
$this->extension_manager->deleteDependant('promotion_total',$name);
$this->extension_manager->delete('promotion_total');
