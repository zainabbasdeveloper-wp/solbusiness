<?php
/**
 * Keyword pages (v2.44.0), from the Search Console report of 22 Dec 2026: pages that Google already shows for
 * searches by SOL's own customers, but too low to be clicked (positions 11 to 60).
 *
 * For each page: the title and description shown in Google, the main heading, and one section that answers the search
 * (text, then questions). These win over the Yoast fields, because several Yoast titles were out of date: the
 * Support Coordination training page was still called "NDIS Registration Services".
 *
 * Searches such as "ndis providers near me" belong to SolDirectory (directory.solbusinessconsultant.com.au), not here.
 * Turn a page off: add_filter( 'sol_kw_pages', … ) and unset its path.
 */

defined( 'ABSPATH' ) || exit;

function sol_kw_pages() {
	static $pages = null;
	if ( null !== $pages ) {
		return $pages;
	}
	$pages = (array) apply_filters( 'sol_kw_pages', array(

		// search engine optimisation/optimization consultant, seo glenroy.
		'/services/search-engine-optimization/' => array(
			'title'   => 'SEO Consultant Melbourne & Australia-Wide | SOL',
			'desc'    => 'Work with an SEO consultant in Glenroy, Melbourne: site audit, keyword research, technical and local SEO, and plain-English monthly reports. Free first call.',
			'h1'      => "Search Engine Optimisation\n[Consultant]",
			'after'   => 'service_details',
			'heading' => 'What does an SEO consultant do?',
			'content' => '<p>A search engine optimisation (SEO) consultant finds out why your website isn\'t showing for the searches your customers make, then fixes it in order of impact. We start with your own Google Search Console data, so the plan is based on real searches, not guesses.</p>'
				. '<ul><li><strong>Audit:</strong> which pages Google shows, for which searches, and what holds them back.</li><li><strong>On-page SEO:</strong> titles, headings, content and internal links matched to what people search for.</li><li><strong>Technical SEO:</strong> indexing, speed, mobile layout and structured data.</li><li><strong>Local SEO:</strong> Google Business Profile and location searches, for businesses in Glenroy, across Melbourne and Australia-wide.</li><li><strong>Reporting:</strong> clicks, enquiries and next steps each month, in plain English.</li></ul>'
				. '<p>Want results sooner while SEO builds? Compare <a href="/services/google-adwords/">Google Ads management</a>, or see SEO inside our <a href="/marketing-packages/">digital marketing packages</a>.</p>',
			'faqs'    => array(
				array( 'How long does SEO take to work?', 'Most websites need several months of steady work. Pages that already sit on page two of Google can move sooner than brand-new pages. We review progress with you every month.' ),
				array( 'Can you guarantee a number one ranking?', 'No, and be careful of anyone who does. Google decides rankings. We agree the work, show you what was done and report the results.' ),
				array( 'Do you only work with NDIS providers?', 'No. We work with small businesses in any industry, and we know the disability sector well.' ),
				array( 'Do I need a new website first?', 'Usually not. We audit the site you have and tell you if anything needs rebuilding.' ),
			),
		),

		// google ads consultant, google ads management, adwords consultant, adwords management services.
		'/services/google-adwords/' => array(
			'title'   => 'Google Ads Consultant & Management Australia | SOL',
			'desc'    => 'Google Ads consultant for small businesses and NDIS providers: campaign set-up, keywords, conversion tracking and monthly management. Free 30-minute call.',
			'h1'      => "Google Ads [Consultant]\n& Management",
			'after'   => 'service_details',
			'heading' => 'What does a Google Ads consultant do?',
			'content' => '<p>A Google Ads consultant sets up and manages your campaigns so your budget goes to people who are ready to enquire. Google Ads used to be called Google AdWords; it is the same service.</p>'
				. '<ul><li><strong>New accounts:</strong> goals, keywords, ads, locations and budget set up properly from the start.</li><li><strong>Existing accounts:</strong> we look for wasted spend, missing negative keywords and tracking that isn\'t recording enquiries.</li><li><strong>Ongoing management:</strong> search terms, bids, ads and landing pages reviewed through agreed reporting cycles.</li></ul>'
				. '<p>Ads bring visitors while you pay for them; <a href="/services/search-engine-optimization/">SEO</a> builds visits over time. Google Ads management is also included in our Growth and Enterprise <a href="/marketing-packages/">marketing packages</a>.</p>',
			'faqs'    => array(
				array( 'Is Google Ads the same as Google AdWords?', 'Yes. Google renamed AdWords to Google Ads in 2018.' ),
				array( 'How much should I spend on Google Ads?', 'It depends on what a click costs in your industry and how many enquiries you need. We look at keyword costs with you before you commit to a budget.' ),
				array( 'Is the ad budget separate from the management fee?', 'Yes. You pay Google for the clicks. The management fee covers our work, and we confirm it in writing first.' ),
				array( 'Can you fix a campaign I already have?', 'Yes. We review the account, explain what we would change and confirm the scope before any paid work.' ),
			),
		),

		// digital marketing packages australia, full digital marketing package, online / internet marketing packages.
		'/marketing-packages/' => array(
			'title'   => 'Digital Marketing Packages Australia: 3 Plans, No Lock-In',
			'desc'    => 'Compare three digital marketing packages side by side: social media, SEO, blog content, Google Ads and email, with prices shown and no lock-in contract.',
			'after'   => 'pricing',
			'heading' => 'Which online marketing package is right for you?',
			'content' => '<ul><li><strong>Starter:</strong> you need a steady, professional presence. Two social platforms, a basic SEO audit with fixes, and Google Business Profile set-up.</li><li><strong>Growth:</strong> you want enquiries, not only visibility. Adds blog content, Google Ads management, email campaigns and an account manager.</li><li><strong>Enterprise:</strong> a full digital marketing package across every channel, with video and a custom dashboard.</li></ul>'
				. '<p>Only need one channel? See <a href="/services/search-engine-optimization/">SEO</a>, <a href="/services/google-adwords/">Google Ads</a> or <a href="/services/website-development/">website development</a>.</p>',
			'faqs'    => array(
				array( 'Is there a lock-in contract?', 'No. The packages run month to month.' ),
				array( 'Does the package price include my Google Ads budget?', 'No. The package covers managing ad spend up to the limit shown. The ad spend itself is paid to Google.' ),
				array( 'Can I change packages later?', 'Yes. You can start small and move up, or add single items from the add-ons list.' ),
				array( 'Are the packages suitable for small businesses?', 'Yes. Starter is made for small businesses that need the basics done consistently.' ),
			),
		),

		// offshore staffing solutions, offshoring solutions.
		'/services/offshore-outsourcing-staff-solutions/' => array(
			'title'   => 'Offshore Staffing Solutions Australia | SOL',
			'desc'    => 'Offshore staffing solutions for Australian businesses: recruitment, onboarding, HR, payroll and day-to-day management, with hourly rates by role.',
			'h1'      => "Offshore Staffing Solutions\n[Made Simple]",
			'after'   => 'service_details',
			'heading' => 'How do offshore staffing solutions work?',
			'content' => '<p>You tell us the role and the hours. We find the person, set them up and look after HR and payroll, and they work as part of your team.</p>'
				. '<ul><li><strong>Good fit:</strong> admin, data entry, customer service, bookkeeping support, marketing and other work done online.</li><li><strong>Not a fit:</strong> hands-on support work, or tasks that must be done by a person licensed or registered in Australia.</li><li><strong>Privacy:</strong> decide early what information offshore staff can see. If you hold NDIS participant or health information, the Australian Privacy Principles still apply when it is handled overseas.</li></ul>'
				. '<p>Prefer a team that handles tasks for you instead? See <a href="/services/admin-back-office-support/">admin and back-office support</a>.</p>',
			'faqs'    => array(
				array( 'What does offshore staffing cost?', 'Rates are hourly and depend on the role and experience. Tell us the position and we will quote it.' ),
				array( 'Who manages the offshore staff member?', 'You direct their daily work. SOL looks after recruitment, onboarding, HR and payroll administration, and you have a dedicated account manager.' ),
				array( 'What is the difference between offshoring and outsourcing?', 'With offshore staffing, a person works as part of your team. With outsourcing, you hand over a task and receive the finished work.' ),
				array( 'Can NDIS providers use offshore staff?', 'Yes, for office work such as rostering admin and data entry, as long as privacy, consent and your own policies cover it.' ),
			),
		),

		// support coordination training for teams (courses are on /training-2/). Google had the NDIS registration title here.
		'/services/ndis-support-coordination-training/' => array(
			'title'   => 'NDIS Support Coordination Training Online | SOL',
			'desc'    => 'Online NDIS support coordination training for individuals and teams: 25 modules over 3 levels, quizzes, scenario assessments and a completion certificate.',
			'after'   => 'service_details',
			'heading' => 'Choosing a support coordination course',
			'content' => '<p>Our support coordinator training is online and self-paced, in three levels. Start where you are:</p>'
				. '<ul><li><strong>Level 1:</strong> new to the NDIS or moving across from support work.</li><li><strong>Level 2:</strong> working as a support coordinator, or about to start.</li><li><strong>Level 3:</strong> experienced coordinators who want complex-case and leadership skills.</li></ul>'
				. '<p>See the lessons in each level on the <a href="/training-2/">support coordinator courses</a> page, or read <a href="/what-is-support-coordination/">what support coordination is</a>. The training is non-accredited professional development.</p>',
			'faqs'    => array(
				array( 'Do I need a qualification to be a support coordinator?', 'The NDIS does not set one required qualification for support coordinators, but employers often ask for relevant experience or study, and specialist roles expect more. Check the job ad and the current NDIS rules.' ),
				array( 'Is the training accredited?', 'No. It is non-accredited professional development. You receive a certificate of completion after passing the assessments.' ),
				array( 'Can I train my whole team?', 'Yes. There are team and organisation options, with completion records for each learner.' ),
				array( 'How long do I have access?', 'Access is for life, so you can learn at your own pace and come back to it.' ),
			),
		),

		// business registration consultants, company registration consultant, business structure consultant.
		'/services/company-business-registration/' => array(
			'title'   => 'Business Registration & Setup Consultants Australia | SOL',
			'desc'    => 'Business setup consultants who help you prepare ASIC company, business name and ABN applications, with tax agent referrals for structure, TFN and GST.',
			'h1'      => "Business Registration\nand [Setup Support]",
			'after'   => 'service_details',
			'heading' => 'Sole trader, company or trust: where to start',
			'content' => '<p>Your business structure affects cost, tax, paperwork and personal liability. Here is the short version, before you get advice:</p>'
				. '<ul><li><strong>Sole trader:</strong> the simplest to start. You and the business are legally the same, so you are personally responsible for its debts.</li><li><strong>Company:</strong> a separate legal entity registered with ASIC. More set-up, yearly fees and director duties.</li><li><strong>Partnership or trust:</strong> used in some family and investment set-ups. Get advice before choosing one.</li></ul>'
				. '<p>This is general information. We help you get organised and prepare the applications, and a registered tax agent advises on the structure that suits you. Starting an NDIS business? See <a href="/services/ndis-registration/">NDIS registration</a>.</p>',
			'faqs'    => array(
				array( 'What does a business registration consultant do?', 'We help you gather the right details, prepare your ASIC company or business name application and your ABN application, and give you a checklist of what to do next.' ),
				array( 'Can you advise which business structure to choose?', 'We explain the options in general terms and refer you to a registered tax agent, who can advise on your own situation.' ),
				array( 'Do I need a company to get an ABN?', 'No. Sole traders, partnerships, trusts and companies can all apply for an ABN if they are running or starting a business.' ),
				array( 'Is registering a business name the same as registering a company?', 'No. A business name is only a trading name. A company is a separate legal entity with its own ACN.' ),
			),
		),

		// ndis consultant (australia), ndis consultants, ndis business consultant, ndis consulting services.
		'/services/ndis-registration/' => array(
			'title'   => 'NDIS Consultants Australia | Provider Registration | SOL',
			'desc'    => 'NDIS consultants for new and growing providers: registration pathway, policies and procedures, and audit preparation. Fixed-price packages, Australia-wide.',
			'after'   => 'service_details',
			'heading' => 'What does an NDIS consultant do?',
			'content' => '<p>An NDIS business consultant helps providers, not participants. We help you work out which registration groups you need, prepare the documents and evidence, and get ready for the audit.</p>'
				. '<ul><li><strong>Before you apply:</strong> registration groups, audit type and a list of what you need.</li><li><strong>Documents:</strong> policies, procedures, forms and registers written for how your business works.</li><li><strong>Audit preparation:</strong> evidence organised for verification or certification.</li><li><strong>After registration:</strong> <a href="/services/bookkeeping-support/">bookkeeping</a>, <a href="/services/website-development/">websites</a>, staff training and compliance systems.</li></ul>'
				. '<p>Compare the <a href="/ndis-packages/">fixed-price NDIS packages</a>. Looking for a provider for yourself or a family member? Search <a href="https://directory.solbusinessconsultant.com.au/find-a-provider">SolDirectory</a>.</p>',
			'faqs'    => array(
				array( 'Do I need a consultant to register as an NDIS provider?', 'No. You can apply on your own through the NDIS Commission. A consultant saves time on documents and audit preparation.' ),
				array( 'Can a consultant guarantee registration?', 'No. An approved quality auditor assesses you and the NDIS Commission makes the decision.' ),
				array( 'Is the audit fee included in your packages?', 'No. The approved quality auditor charges a separate fee, and you choose the auditor.' ),
				array( 'Do you work outside Melbourne?', 'Yes. We are based in Glenroy, Victoria, and work with providers across Australia online and by phone.' ),
			),
		),
	) );
	return $pages;
}

/** This page's entry, or an empty array. */
function sol_kw_page() {
	if ( is_admin() || ! is_page() ) {
		return array();
	}
	$path  = '/' . trim( (string) wp_parse_url( (string) get_permalink( get_queried_object_id() ), PHP_URL_PATH ), '/' ) . '/';
	$pages = sol_kw_pages();
	return isset( $pages[ $path ] ) ? $pages[ $path ] : array();
}

/* Title and description in Google and when shared. Runs after the theme's other fill-ins, before the length guard (200). */
foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'pre_get_document_title' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $title ) {
		$p = sol_kw_page();
		return empty( $p['title'] ) ? $title : $p['title'];
	}, 150 );
}
foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description', 'sol_meta_description' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $desc ) {
		$p = sol_kw_page();
		return empty( $p['desc'] ) ? $desc : $p['desc'];
	}, 150 );
}
unset( $sol_hook );

/* Main heading (service pages). */
add_filter( 'sol_service_heading', function ( $heading ) {
	$p = sol_kw_page();
	return empty( $p['h1'] ) ? $heading : $p['h1'];
} );

/* The answer section, once, straight after the page's details (or its pricing). */
add_action( 'sol_after_row', function ( $layout ) {
	static $done = false;
	$p = $done ? array() : sol_kw_page();
	if ( ! $p || $layout !== $p['after'] ) {
		return;
	}
	$done = true;
	sol_render_row( array( 'acf_fc_layout' => 'rich_text', 'section_id' => 'guide', 'background' => 'chalk', 'heading' => $p['heading'], 'content' => $p['content'] ) );
	sol_render_row( array(
		'acf_fc_layout' => 'faq',
		'section_id'    => 'common-questions',
		'heading'       => 'Common questions',
		'schema'        => 1,
		'items'         => array_map( function ( $f ) {
			return array( 'question' => $f[0], 'answer' => $f[1] );
		}, $p['faqs'] ),
	) );
} );
