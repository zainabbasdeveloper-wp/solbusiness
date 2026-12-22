<?php
/**
 * Blog draft "How to Find NDIS Clients" (v2.44.0). Added once as an unpublished DRAFT, on an administrator's
 * dashboard visit, for the SOL team to review and publish from Posts → Drafts. Deleting it does not bring it back.
 */

defined( 'ABSPATH' ) || exit;

function sol_find_clients_content() {
	$p = function ( $t ) { return "<!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph -->\n\n"; };
	$h = function ( $t ) { return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">$t</h2>\n<!-- /wp:heading -->\n\n"; };
	$l = function ( $items ) {
		return "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( '', array_map( function ( $i ) { return "<!-- wp:list-item -->\n<li>$i</li>\n<!-- /wp:list-item -->"; }, $items ) ) . "</ul>\n<!-- /wp:list -->\n\n";
	};
	return $p( 'The most reliable ways to find NDIS clients are referrals from support coordinators, a clear website that shows up in local searches, up-to-date directory listings, and participants who recommend you. Start with one service and one area, then build from there.' )
		. $h( '1. Be clear about who you help' )
		. $p( 'Write one sentence with the support, the area and the people you suit. For example: "Community access for young adults in Melbourne\'s north, including weekends." It is easier to refer someone to that than to "all NDIS services, all areas".' )
		. $h( '2. Build relationships with support coordinators' )
		. $p( 'Support coordinators help participants find and compare providers. Make it easy for them:' )
		. $l( array( 'Send a one-page summary: supports, suburbs, languages, availability and a direct contact.', 'Tell them when your availability changes.', 'Reply to referrals the same day, even when the answer is no.', 'Never offer payments or gifts for referrals. Participants choose their own providers, and conflicts of interest must be managed.' ) )
		. $h( '3. How to find self-managed NDIS clients' )
		. $p( 'People who self-manage their funding arrange and pay for supports themselves, and can choose registered or unregistered providers for most supports. Some supports can only be delivered by registered providers, so check the current rules with the <a href="https://www.ndiscommission.gov.au/">NDIS Commission</a>.' )
		. $l( array( 'Show your prices, or explain how you set them.', 'Send clear invoices with the details needed for a claim.', 'Offer a simple service agreement in plain English.', 'Join local disability groups and events, and be helpful before you promote anything.' ) )
		. $h( '4. Show up in local Google searches' )
		. $l( array( 'Set up a free Google Business Profile, if you meet customers in person.', 'Give each main support its own page on your website, with the areas you cover.', 'Put your phone number and enquiry form where people can see them on a phone.', 'Make the site accessible: readable text, clear headings and good contrast.' ) )
		. $p( 'Our guide to <a href="/website-development-ndis-providers/">websites for NDIS providers</a> covers what to include, and our <a href="/services/search-engine-optimization/">SEO consultants</a> can help you get found.' )
		. $h( '5. List your business in provider directories' )
		. $p( 'Registered providers appear in the NDIS provider finder, so keep your details current. You can also create a profile on <a href="https://directory.solbusinessconsultant.com.au/">SolDirectory</a>, our provider directory.' )
		. $h( '6. Look after the clients you have' )
		. $p( 'Turning up on time, sending the same workers and fixing problems quickly bring more recommendations than any ad. Ask for feedback often. Get written consent before you share anyone\'s story or photo.' )
		. $h( 'What to avoid' )
		. $l( array( 'Pressuring people to sign, or offering incentives to change providers.', 'Saying you are "NDIS registered" when you are not, or that the NDIS endorses you.', 'Buying lists of participants\' details.', 'Promising supports you don\'t have the staff to deliver.' ) )
		. $h( 'Not set up yet?' )
		. $p( 'Take the free <a href="/readiness-quiz/">NDIS readiness quiz</a>, or <a href="/book-consultation/">book a free 30-minute consultation</a> and we will help you plan the next step.' )
		. $p( '<em>General information only. SOL Business Consultant is independent and not affiliated with the NDIA or the NDIS Commission.</em>' );
}

add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || get_option( 'sol_draft_find_clients' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'sol_draft_find_clients', 1, false ); // First, so it can never be added twice.
	if ( get_page_by_path( 'how-to-find-ndis-clients', OBJECT, 'post' ) ) {
		return;
	}
	$id = wp_insert_post( wp_slash( array(
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_name'    => 'how-to-find-ndis-clients',
		'post_title'   => 'How to Find NDIS Clients: 6 Ways That Work for Providers',
		'post_excerpt' => 'How to find NDIS clients, including self-managed participants: support coordinators, local search, directories and referrals, and what to avoid.',
		'post_content' => sol_find_clients_content(),
	) ) );
	if ( $id && ! is_wp_error( $id ) ) {
		update_post_meta( $id, '_yoast_wpseo_title', 'How to Find NDIS Clients: 6 Ways for Providers | SOL' );
		update_post_meta( $id, '_yoast_wpseo_metadesc', 'How to find NDIS clients, including self-managed participants: support coordinators, local search, directories and referrals, and what to avoid.' );
		$cat = get_category_by_slug( 'ndis' );
		if ( $cat ) {
			wp_set_post_categories( $id, array( (int) $cat->term_id ) );
		}
	}
} );
