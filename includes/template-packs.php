<?php
/**
 * Built-in template packs: ready-made notes and pages grouped by theme
 * (Household, School, Health, Travel, Kitchen). They ship with the plugin,
 * need no download, and are copied into the workspace when used, so edits
 * never change the original.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small builders for pack content. Ids only need to be unique inside one
 * template: the app gives every block and item a fresh id when it is used.
 */
function famnb_pack_text( $id, $html ) {
	return array(
		'id'      => 'blk_' . $id,
		'type'    => 'rich-text',
		'content' => $html,
	);
}

/** Checklist block from [ text, category ] pairs. */
function famnb_pack_checklist( $id, $items ) {
	$out = array();
	foreach ( $items as $i => $item ) {
		$out[] = array(
			'id'        => 'item_' . $id . '_' . $i,
			'text'      => $item[0],
			'category'  => $item[1] ?? '',
			'completed' => false,
		);
	}
	return array(
		'id'    => 'blk_' . $id,
		'type'  => 'checklist',
		'items' => $out,
	);
}

/** Links block with category hints and no links yet. */
function famnb_pack_links( $id, $hints, $title = '' ) {
	return array(
		'id'            => 'blk_' . $id,
		'type'          => 'links',
		'title'         => $title,
		'categoryHints' => $hints,
		'items'         => array(),
	);
}

/** Empty Contacts block with a title. */
function famnb_pack_contacts( $id, $title ) {
	return array(
		'id'    => 'blk_' . $id,
		'type'  => 'contacts',
		'title' => $title,
		'items' => array(),
	);
}

/** Chore chart block from [ text, category ] pairs. */
function famnb_pack_chores( $id, $rows ) {
	$out = array();
	foreach ( $rows as $i => $row ) {
		$out[] = array(
			'id'       => 'row_' . $id . '_' . $i,
			'text'     => $row[0],
			'category' => $row[1] ?? '',
			'days'     => array_fill( 0, 7, false ),
		);
	}
	return array(
		'id'   => 'blk_' . $id,
		'type' => 'chore-chart',
		'rows' => $out,
	);
}

/** Empty Dates block with a title. */
function famnb_pack_dates( $id, $title ) {
	return array(
		'id'    => 'blk_' . $id,
		'type'  => 'dates',
		'title' => $title,
		'items' => array(),
	);
}

/** One page (tab). */
function famnb_pack_page( $id, $title, $blocks ) {
	return array(
		'id'     => 'tab_' . $id,
		'title'  => $title,
		'blocks' => $blocks,
	);
}

/** "<h3>Title</h3>" with escaped text. */
function famnb_pack_h( $text, $level = 3 ) {
	return '<h' . $level . '>' . esc_html( $text ) . '</h' . $level . '>';
}

/** "<p><strong>Label</strong> </p>" lines for a fill-in form. */
function famnb_pack_fields( $labels ) {
	$html = '';
	foreach ( $labels as $label ) {
		$html .= '<p><strong>' . esc_html( $label ) . '</strong> </p>';
	}
	return $html;
}

/** A callout box. Tone: info, warn or tip. */
function famnb_pack_callout( $tone, $text ) {
	return '<div class="fn-callout" data-tone="' . esc_attr( $tone ) . '"><p>' . esc_html( $text ) . '</p></div>';
}

/**
 * The packs. Each pack: title, icon, description, templates. Each template:
 * kind (note or page), title, icon, description, content ({ tabs: [...] }).
 *
 * @return array pack slug => pack.
 */
function famnb_template_packs() {
	$bookmark_pages = array(
		famnb_pack_page( 'family', __( 'Family', 'family-notebook' ), array( famnb_pack_links( 'family_links', array( __( 'Calendars', 'family-notebook' ), __( 'Photos', 'family-notebook' ), __( 'Health', 'family-notebook' ) ) ) ) ),
		famnb_pack_page( 'school', __( 'School', 'family-notebook' ), array( famnb_pack_links( 'school_links', array( __( 'Portals', 'family-notebook' ), __( 'Teachers', 'family-notebook' ), __( 'Activities', 'family-notebook' ) ) ) ) ),
		famnb_pack_page( 'money', __( 'Money', 'family-notebook' ), array( famnb_pack_links( 'money_links', array( __( 'Banking', 'family-notebook' ), __( 'Bills', 'family-notebook' ), __( 'Insurance', 'family-notebook' ) ) ) ) ),
		famnb_pack_page( 'home', __( 'Home', 'family-notebook' ), array( famnb_pack_links( 'home_links', array( __( 'Utilities', 'family-notebook' ), __( 'Repairs', 'family-notebook' ), __( 'Manuals', 'family-notebook' ) ) ) ) ),
		famnb_pack_page( 'shopping', __( 'Shopping', 'family-notebook' ), array( famnb_pack_links( 'shopping_links', array( __( 'Groceries', 'family-notebook' ), __( 'Wish lists', 'family-notebook' ), __( 'Gift ideas', 'family-notebook' ) ) ) ) ),
	);

	$packs = array(
		'household' => array(
			'title'       => __( 'Household', 'family-notebook' ),
			'icon'        => '🏠',
			'description' => __( 'Bookmarks, emergency info, Wi-Fi and utilities, home upkeep and chores.', 'family-notebook' ),
			'templates'   => array(
				'bookmarks'        => array(
					'kind'        => 'note',
					'title'       => __( 'Bookmarks', 'family-notebook' ),
					'icon'        => '🔗',
					'description' => __( 'One place for the family\'s links, with pages for Family, School, Money, Home and Shopping.', 'family-notebook' ),
					'content'     => array( 'tabs' => $bookmark_pages ),
				),
				'emergency-info'   => array(
					'kind'        => 'note',
					'title'       => __( 'Emergency info', 'family-notebook' ),
					'icon'        => '🚨',
					'description' => __( 'Who to call, medical details and where the shut-off valves are, for sitters and guests.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'calls',
								__( 'Who to call', 'family-notebook' ),
								array(
									famnb_pack_text( 'calls_note', famnb_pack_callout( 'warn', __( 'In an emergency, call your local emergency number first.', 'family-notebook' ) ) . famnb_pack_fields( array( __( 'Our address:', 'family-notebook' ), __( 'Nearest hospital:', 'family-notebook' ) ) ) ),
									famnb_pack_contacts( 'calls_people', __( 'Emergency contacts', 'family-notebook' ) ),
								)
							),
							famnb_pack_page(
								'medical',
								__( 'Medical', 'family-notebook' ),
								array( famnb_pack_text( 'medical_info', famnb_pack_h( __( 'For each person', 'family-notebook' ) ) . famnb_pack_fields( array( __( 'Name:', 'family-notebook' ), __( 'Allergies:', 'family-notebook' ), __( 'Medicines:', 'family-notebook' ), __( 'Doctor:', 'family-notebook' ) ) ) ) )
							),
							famnb_pack_page(
								'house',
								__( 'House', 'family-notebook' ),
								array( famnb_pack_text( 'house_info', famnb_pack_fields( array( __( 'Water shut-off:', 'family-notebook' ), __( 'Breaker panel:', 'family-notebook' ), __( 'Gas valve:', 'family-notebook' ), __( 'Spare key:', 'family-notebook' ), __( 'First aid kit:', 'family-notebook' ), __( 'Fire extinguisher:', 'family-notebook' ) ) ) ) )
							),
						),
					),
				),
				'wifi-utilities'   => array(
					'kind'        => 'note',
					'title'       => __( 'Wi-Fi and utilities', 'family-notebook' ),
					'icon'        => '📶',
					'description' => __( 'Network names and passwords, plus who provides power, water, internet and the rest.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'wifi',
								__( 'Wi-Fi', 'family-notebook' ),
								array( famnb_pack_text( 'wifi_info', famnb_pack_h( __( 'Home network', 'family-notebook' ) ) . '<pre class="fn-code"><code>' . esc_html( __( 'Network:', 'family-notebook' ) ) . "\n" . esc_html( __( 'Password:', 'family-notebook' ) ) . '</code></pre>' . famnb_pack_h( __( 'Guest network', 'family-notebook' ) ) . '<pre class="fn-code"><code>' . esc_html( __( 'Network:', 'family-notebook' ) ) . "\n" . esc_html( __( 'Password:', 'family-notebook' ) ) . '</code></pre>' . famnb_pack_callout( 'tip', __( 'The router is in:', 'family-notebook' ) ) ) )
							),
							famnb_pack_page(
								'utilities',
								__( 'Utilities', 'family-notebook' ),
								array(
									famnb_pack_contacts( 'utility_people', __( 'Providers', 'family-notebook' ) ),
									famnb_pack_links( 'utility_links', array( __( 'Power', 'family-notebook' ), __( 'Water', 'family-notebook' ), __( 'Internet', 'family-notebook' ), __( 'Phone', 'family-notebook' ) ), __( 'Accounts', 'family-notebook' ) ),
								)
							),
						),
					),
				),
				'home-maintenance' => array(
					'kind'        => 'note',
					'title'       => __( 'Home maintenance', 'family-notebook' ),
					'icon'        => '🔧',
					'description' => __( 'A checklist of regular jobs around the house and a log of repairs.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'jobs',
								__( 'Regular jobs', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'jobs_list',
										array(
											array( __( 'Test smoke and CO alarms', 'family-notebook' ), __( 'Monthly', 'family-notebook' ) ),
											array( __( 'Clean the dishwasher filter', 'family-notebook' ), __( 'Monthly', 'family-notebook' ) ),
											array( __( 'Replace the furnace or AC filter', 'family-notebook' ), __( 'Every season', 'family-notebook' ) ),
											array( __( 'Clean the gutters', 'family-notebook' ), __( 'Every season', 'family-notebook' ) ),
											array( __( 'Check the fire extinguisher', 'family-notebook' ), __( 'Yearly', 'family-notebook' ) ),
											array( __( 'Service the heating', 'family-notebook' ), __( 'Yearly', 'family-notebook' ) ),
										)
									),
								)
							),
							famnb_pack_page(
								'repairs',
								__( 'Repairs log', 'family-notebook' ),
								array( famnb_pack_text( 'repairs_log', famnb_pack_h( __( 'Repairs', 'family-notebook' ) ) . '<ul><li>' . esc_html( __( 'Date, what was fixed, who did it, cost', 'family-notebook' ) ) . '</li></ul>' ) )
							),
						),
					),
				),
				'family-dates'     => array(
					'kind'        => 'note',
					'title'       => __( 'Family dates', 'family-notebook' ),
					'icon'        => '🎂',
					'description' => __( 'Birthdays, anniversaries and renewals, shown in Upcoming before they come round.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page( 'birthdays', __( 'Birthdays', 'family-notebook' ), array( famnb_pack_dates( 'birthdays_dates', __( 'Birthdays and anniversaries', 'family-notebook' ) ) ) ),
							famnb_pack_page( 'renewals', __( 'Renewals', 'family-notebook' ), array( famnb_pack_dates( 'renewal_dates', __( 'Renewals and bills', 'family-notebook' ) ) ) ),
						),
					),
				),
				'chores'           => array(
					'kind'        => 'note',
					'title'       => __( 'Weekly chores', 'family-notebook' ),
					'icon'        => '🧹',
					'description' => __( 'A chore chart to tick off through the week.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'chores',
								__( 'This week', 'family-notebook' ),
								array(
									famnb_pack_chores(
										'chores_chart',
										array(
											array( __( 'Make bed', 'family-notebook' ), __( 'Every day', 'family-notebook' ) ),
											array( __( 'Set the table', 'family-notebook' ), __( 'Every day', 'family-notebook' ) ),
											array( __( 'Take out the bins', 'family-notebook' ), __( 'Weekly', 'family-notebook' ) ),
											array( __( 'Tidy room', 'family-notebook' ), __( 'Weekly', 'family-notebook' ) ),
										)
									),
								)
							),
						),
					),
				),
			),
		),
		'school'    => array(
			'title'       => __( 'School', 'family-notebook' ),
			'icon'        => '🎒',
			'description' => __( 'Class contacts, the weekly schedule, school links and supplies.', 'family-notebook' ),
			'templates'   => array(
				'school-year'    => array(
					'kind'        => 'note',
					'title'       => __( 'School year', 'family-notebook' ),
					'icon'        => '🏫',
					'description' => __( 'Everything for one child\'s school year: contacts, schedule, links and supplies.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page( 'contacts', __( 'Contacts', 'family-notebook' ), array( famnb_pack_contacts( 'class_people', __( 'Teachers and school office', 'family-notebook' ) ) ) ),
							famnb_pack_page( 'schedule', __( 'Schedule', 'family-notebook' ), array( famnb_pack_dates( 'school_dates', __( 'School dates', 'family-notebook' ) ), famnb_pack_text( 'schedule_days', famnb_pack_fields( array( __( 'Monday:', 'family-notebook' ), __( 'Tuesday:', 'family-notebook' ), __( 'Wednesday:', 'family-notebook' ), __( 'Thursday:', 'family-notebook' ), __( 'Friday:', 'family-notebook' ) ) ) . famnb_pack_callout( 'info', __( 'Pick-up time:', 'family-notebook' ) ) ) ) ),
							famnb_pack_page( 'links', __( 'Links', 'family-notebook' ), array( famnb_pack_links( 'school_portals', array( __( 'Portals', 'family-notebook' ), __( 'Homework', 'family-notebook' ), __( 'Activities', 'family-notebook' ) ) ) ) ),
							famnb_pack_page(
								'supplies',
								__( 'Supplies', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'supplies_list',
										array(
											array( __( 'Backpack', 'family-notebook' ), '' ),
											array( __( 'Lunch box and water bottle', 'family-notebook' ), '' ),
											array( __( 'Pencils and pens', 'family-notebook' ), '' ),
											array( __( 'Notebooks', 'family-notebook' ), '' ),
											array( __( 'Gym clothes', 'family-notebook' ), '' ),
										)
									),
								)
							),
						),
					),
				),
				'class-contacts' => array(
					'kind'        => 'page',
					'title'       => __( 'Class contacts', 'family-notebook' ),
					'icon'        => '📇',
					'description' => __( 'A page for teachers, the office and other parents.', 'family-notebook' ),
					'content'     => array( 'tabs' => array( famnb_pack_page( 'class', __( 'Class contacts', 'family-notebook' ), array( famnb_pack_contacts( 'class_list', __( 'Class contacts', 'family-notebook' ) ) ) ) ) ),
				),
			),
		),
		'health'    => array(
			'title'       => __( 'Health', 'family-notebook' ),
			'icon'        => '🩺',
			'description' => __( 'Doctors, medicines and a log of visits.', 'family-notebook' ),
			'templates'   => array(
				'family-health' => array(
					'kind'        => 'note',
					'title'       => __( 'Family health', 'family-notebook' ),
					'icon'        => '❤️',
					'description' => __( 'Doctors and dentists, current medicines and notes from each visit.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page( 'doctors', __( 'Doctors', 'family-notebook' ), array( famnb_pack_contacts( 'doctor_people', __( 'Doctors, dentists and pharmacy', 'family-notebook' ) ) ) ),
							famnb_pack_page( 'medicines', __( 'Medicines', 'family-notebook' ), array( famnb_pack_text( 'medicine_list', famnb_pack_callout( 'warn', __( 'Allergies:', 'family-notebook' ) ) . famnb_pack_h( __( 'Current medicines', 'family-notebook' ) ) . '<ul><li>' . esc_html( __( 'Name, dose, when, for whom', 'family-notebook' ) ) . '</li></ul>' ) ) ),
							famnb_pack_page( 'visits', __( 'Visits', 'family-notebook' ), array( famnb_pack_text( 'visit_log', famnb_pack_callout( 'tip', __( 'Type / and choose "Doctor visit" to add notes for a visit.', 'family-notebook' ) ) ) ) ),
						),
					),
				),
				'medicine-list' => array(
					'kind'        => 'page',
					'title'       => __( 'Medicine list', 'family-notebook' ),
					'icon'        => '💊',
					'description' => __( 'A page listing medicines, doses and times.', 'family-notebook' ),
					'content'     => array( 'tabs' => array( famnb_pack_page( 'meds', __( 'Medicines', 'family-notebook' ), array( famnb_pack_text( 'meds_list', famnb_pack_callout( 'warn', __( 'Allergies:', 'family-notebook' ) ) . '<ul><li>' . esc_html( __( 'Name, dose, when, for whom', 'family-notebook' ) ) . '</li></ul>' ) ) ) ) ),
				),
			),
		),
		'travel'    => array(
			'title'       => __( 'Travel', 'family-notebook' ),
			'icon'        => '✈️',
			'description' => __( 'Packing lists, the plan for each day and travel documents.', 'family-notebook' ),
			'templates'   => array(
				'trip-plan'    => array(
					'kind'        => 'note',
					'title'       => __( 'Trip plan', 'family-notebook' ),
					'icon'        => '🧳',
					'description' => __( 'Packing, a day-by-day plan, documents and contacts for one trip.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'packing',
								__( 'Packing', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'packing_list',
										array(
											array( __( 'Clothes for each day', 'family-notebook' ), __( 'Clothes', 'family-notebook' ) ),
											array( __( 'Pyjamas', 'family-notebook' ), __( 'Clothes', 'family-notebook' ) ),
											array( __( 'Toothbrushes', 'family-notebook' ), __( 'Toiletries', 'family-notebook' ) ),
											array( __( 'Medicines', 'family-notebook' ), __( 'Toiletries', 'family-notebook' ) ),
											array( __( 'Chargers', 'family-notebook' ), __( 'Gear', 'family-notebook' ) ),
											array( __( 'Snacks for the journey', 'family-notebook' ), __( 'Gear', 'family-notebook' ) ),
										)
									),
								)
							),
							famnb_pack_page( 'plan', __( 'Day by day', 'family-notebook' ), array( famnb_pack_text( 'plan_days', famnb_pack_h( __( 'Day 1', 'family-notebook' ) ) . '<p></p>' . famnb_pack_h( __( 'Day 2', 'family-notebook' ) ) . '<p></p>' ) ) ),
							famnb_pack_page(
								'documents',
								__( 'Documents', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'documents_list',
										array(
											array( __( 'Passports or ID', 'family-notebook' ), '' ),
											array( __( 'Tickets and bookings', 'family-notebook' ), '' ),
											array( __( 'Travel insurance', 'family-notebook' ), '' ),
										)
									),
									famnb_pack_contacts( 'trip_people', __( 'Where we stay', 'family-notebook' ) ),
								)
							),
						),
					),
				),
				'packing-list' => array(
					'kind'        => 'page',
					'title'       => __( 'Packing list', 'family-notebook' ),
					'icon'        => '🎒',
					'description' => __( 'A packing checklist for one person.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'pack',
								__( 'Packing', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'pack_list',
										array(
											array( __( 'Clothes for each day', 'family-notebook' ), __( 'Clothes', 'family-notebook' ) ),
											array( __( 'Toothbrush', 'family-notebook' ), __( 'Toiletries', 'family-notebook' ) ),
											array( __( 'Charger', 'family-notebook' ), __( 'Gear', 'family-notebook' ) ),
										)
									),
								)
							),
						),
					),
				),
			),
		),
		'kitchen'   => array(
			'title'       => __( 'Kitchen', 'family-notebook' ),
			'icon'        => '🍳',
			'description' => __( 'The week\'s meals, the grocery list and pantry staples.', 'family-notebook' ),
			'templates'   => array(
				'weekly-meals' => array(
					'kind'        => 'note',
					'title'       => __( 'Weekly meals', 'family-notebook' ),
					'icon'        => '🥗',
					'description' => __( 'Plan dinners for the week and keep the shopping list next to it.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page( 'meals', __( 'Meals', 'family-notebook' ), array( famnb_pack_text( 'meals_week', famnb_pack_fields( array( __( 'Monday:', 'family-notebook' ), __( 'Tuesday:', 'family-notebook' ), __( 'Wednesday:', 'family-notebook' ), __( 'Thursday:', 'family-notebook' ), __( 'Friday:', 'family-notebook' ), __( 'Saturday:', 'family-notebook' ), __( 'Sunday:', 'family-notebook' ) ) ) ) ) ),
							famnb_pack_page( 'shopping', __( 'Shopping', 'family-notebook' ), array( famnb_pack_checklist( 'meals_shop', array() ) ) ),
						),
					),
				),
				'grocery-list' => array(
					'kind'        => 'note',
					'title'       => __( 'Grocery list', 'family-notebook' ),
					'icon'        => '🛒',
					'description' => __( 'A shopping list sorted by aisle.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'list',
								__( 'List', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'grocery_items',
										array(
											array( __( 'Apples', 'family-notebook' ), __( 'Produce', 'family-notebook' ) ),
											array( __( 'Milk', 'family-notebook' ), __( 'Dairy', 'family-notebook' ) ),
											array( __( 'Bread', 'family-notebook' ), __( 'Bakery', 'family-notebook' ) ),
											array( __( 'Pasta', 'family-notebook' ), __( 'Pantry', 'family-notebook' ) ),
										)
									),
								)
							),
						),
					),
				),
				'pantry'       => array(
					'kind'        => 'page',
					'title'       => __( 'Pantry staples', 'family-notebook' ),
					'icon'        => '🥫',
					'description' => __( 'A page of things to keep in stock; untick what runs out.', 'family-notebook' ),
					'content'     => array(
						'tabs' => array(
							famnb_pack_page(
								'pantry',
								__( 'Pantry', 'family-notebook' ),
								array(
									famnb_pack_checklist(
										'pantry_items',
										array(
											array( __( 'Rice', 'family-notebook' ), __( 'Pantry', 'family-notebook' ) ),
											array( __( 'Olive oil', 'family-notebook' ), __( 'Pantry', 'family-notebook' ) ),
											array( __( 'Eggs', 'family-notebook' ), __( 'Fridge', 'family-notebook' ) ),
											array( __( 'Frozen peas', 'family-notebook' ), __( 'Freezer', 'family-notebook' ) ),
										)
									),
								)
							),
						),
					),
				),
			),
		),
	);

	/**
	 * Filters the built-in template packs.
	 *
	 * @param array $packs pack slug => [ title, icon, description, templates => [ slug => [ kind, title, icon, description, content ] ] ].
	 */
	return apply_filters( 'famnb_template_packs', $packs );
}
