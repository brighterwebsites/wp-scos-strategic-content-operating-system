<?php
// Content Architecture v2 taxonomy (#170): Meta_Fields::normalise() and the
// migration rules in Taxonomy_Migration::decide(). Pure: writes nothing.
// On a site with SCOS: wp eval-file ca-taxonomy-test.php <path-to-ca-taxonomy-cases.json>
use SiteEssentials\Modules\ContentArchitecture\CA_Defaults;
use SiteEssentials\Modules\ContentArchitecture\Meta_Fields;
use SiteEssentials\Modules\ContentArchitecture\Taxonomy_Migration;

$file  = $args[0] ?? __DIR__ . '/fixtures/ca-taxonomy-cases.json';
$cases = json_decode( file_get_contents( $file ), true );
$fail  = 0;
$total = 0;

foreach ( $cases['normalise'] as $c ) {
	$total++;
	$got = Meta_Fields::normalise( $c['field'], $c['value'], $c['post_type'] ?? '' );
	if ( $got !== $c['out'] ) {
		$fail++;
		echo "FAIL normalise {$c['why']}: {$c['field']} '{$c['value']}' → '{$got}', want '{$c['out']}'\n";
	}
}

// Every old key in legacy_map() must land on a valid v2 key.
foreach ( Meta_Fields::legacy_map() as $field => $map ) {
	$valid = 'intent' === $field ? Meta_Fields::intent_options() : Meta_Fields::purpose_options();
	foreach ( $map as $old => $new ) {
		$total++;
		if ( '' === $new || ! isset( $valid[ $new ] ) ) {
			$fail++;
			echo "FAIL legacy_map {$field} {$old} → '{$new}' is not a v2 key\n";
		}
	}
}

// decide() takes the real CA_Defaults, minus any site filter.
remove_all_filters( 'scos_ca_defaults' );
foreach ( $cases['decide'] as $c ) {
	$total++;
	$got = Taxonomy_Migration::decide( $c['field'], $c['stored'], $c['legacy'], $c['post_type'], CA_Defaults::for_post_type( $c['post_type'] ) );
	if ( $got['new'] !== $c['new'] || $got['rule'] !== $c['rule'] ) {
		$fail++;
		echo "FAIL decide {$c['why']}: got '{$got['new']}' / '{$got['rule']}', want '{$c['new']}' / '{$c['rule']}'\n";
	}
	// Idempotent: deciding again on the new value changes nothing.
	if ( ! in_array( $got['rule'], [ '', 'UNKNOWN' ], true ) ) {
		$total++;
		$again = Taxonomy_Migration::decide( $c['field'], $got['new'], $c['legacy'], $c['post_type'], CA_Defaults::for_post_type( $c['post_type'] ) );
		if ( '' !== $again['rule'] ) {
			$fail++;
			echo "FAIL idempotent {$c['why']}: second pass rule '{$again['rule']}'\n";
		}
	}
}

echo ( $total - $fail ) . "/{$total} pass\n";
