<?php
/**
 * A v0.1 database (schema 1): the two CREATE TABLE statements as v0.1 wrote them, without `split`, and one
 * running and one complete test with their counts (SPEC §12, v0.2 tests). Used by UpgradeV02Test.
 *
 * @package Performant\AbTesting
 */

return static function ( string $tests, string $counts, string $charset ): array {
	return array(
		'tables' => array(
			"CREATE TABLE {$tests} (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  goal varchar(8) NOT NULL DEFAULT '',
  goal_target varchar(200) NOT NULL DEFAULT '',
  baseline smallint(5) unsigned NOT NULL DEFAULT 0,
  lift smallint(5) unsigned NOT NULL DEFAULT 0,
  planned int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(8) NOT NULL DEFAULT '',
  shown char(1) NOT NULL DEFAULT 'a',
  result varchar(16) NOT NULL DEFAULT '',
  started datetime NULL DEFAULT NULL,
  ended datetime NULL DEFAULT NULL,
  created datetime NOT NULL,
  modified datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY status (status)
) {$charset};",
			"CREATE TABLE {$counts} (
  test_id int(10) unsigned NOT NULL,
  metric varchar(8) NOT NULL,
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (test_id,metric)
) {$charset};",
		),
		'tests'  => array(
			array(
				'id'          => 1,
				'name'        => 'Hero headline',
				'post_id'     => 7,
				'goal'        => 'click',
				'goal_target' => '.cta',
				'baseline'    => 40,
				'lift'        => 200,
				'planned'     => 12000,
				'status'      => 'running',
				'shown'       => 'a',
				'result'      => '',
				'started'     => '2026-11-01 09:00:00',
				'ended'       => null,
				'created'     => '2026-10-30 12:00:00',
				'modified'    => '2026-11-01 09:00:00',
			),
			array(
				'id'          => 2,
				'name'        => 'Signup button',
				'post_id'     => 8,
				'goal'        => 'submit',
				'goal_target' => '#signup',
				'baseline'    => 25,
				'lift'        => 300,
				'planned'     => 9000,
				'status'      => 'complete',
				'shown'       => 'b',
				'result'      => 'b_better',
				'started'     => '2026-09-01 09:00:00',
				'ended'       => '2026-10-15 03:00:00',
				'created'     => '2026-08-30 12:00:00',
				'modified'    => '2026-10-15 03:00:00',
			),
		),
		'counts' => array(
			array( 1, 'view_a', 3012 ),
			array( 1, 'view_b', 2987 ),
			array( 1, 'conv_a', 121 ),
			array( 1, 'conv_b', 140 ),
			array( 2, 'view_a', 4500 ),
			array( 2, 'view_b', 4511 ),
			array( 2, 'conv_a', 110 ),
			array( 2, 'conv_b', 170 ),
			array( 2, 'late', 4 ),
		),
		'map'    => '7:1:ra,8:2:cb',
	);
};
