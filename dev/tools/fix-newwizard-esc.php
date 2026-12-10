<?php
$file = dirname( __DIR__, 2 ) . '/Postman/Wizard/NewWizard.php';
$c    = file_get_contents( $file );
$orig = $c;
$c    = preg_replace(
	'/value="\'\.\$([a-zA-Z0-9_]+)\.\'"/',
	'value="\' . esc_attr( $\1 ) . \'"',
	$c
);
$c = preg_replace(
	'/href="\'\.\$([a-zA-Z0-9_]+)\.\'"/',
	'href="\' . esc_url( $\1 ) . \'"',
	$c
);
if ( $c !== $orig ) {
	file_put_contents( $file, $c );
	echo "updated\n";
} else {
	echo "no changes\n";
}