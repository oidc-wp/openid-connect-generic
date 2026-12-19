<?php
/**
 * Test template: prints, opens its own buffer, then fails.
 *
 * @package OpenID_Connect_Generic
 */

echo 'partial output';
ob_start();
echo 'nested output';
throw new RuntimeException( 'Template failed.' );
