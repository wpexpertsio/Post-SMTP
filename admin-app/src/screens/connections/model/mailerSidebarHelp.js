/**
 * Sidebar “Setup Guide” / “Need a hand?” copy per mailer (Figma 1963:21866, 672:5704).
 */

const SETUP_TAG = 'SETUP GUIDE';

const EXPERT_CARD = {
	tag: 'Need a hand?',
	title: 'Expert configuration session',
	body: 'Get 1:1 help setting up your mailer.',
	cta: 'Book now',
	url: 'https://postmansmtp.com/pricing/',
};

const DOCS_MAILER_GUIDE =
	'https://postmansmtp.com/documentation/sockets-addons/post-smtp-complete-mailer-guide/';

const SETUP_LINK_CTA = 'View Documentation';

/**
 * @param {string} title
 * @param {string} body
 * @param {string} url
 * @param {object} [overrides]
 */
function setupCard( title, body, url, overrides = {} ) {
	return {
		tag: SETUP_TAG,
		title,
		body,
		cta: SETUP_LINK_CTA,
		url,
		...overrides,
	};
}

/**
 * @param {string} providerName Display name in title/body
 * @param {string} url
 * @param {object} [overrides]
 */
function mailerGuide( providerName, url, overrides = {} ) {
	return setupCard(
		`${ providerName } Setup Guide`,
		`Learn how to connect ${ providerName } with Post SMTP.`,
		url,
		overrides
	);
}

/** @type {Record<string, ReturnType<typeof setupCard>>} */
const MAILER_SETUP = {
	gmail_api: mailerGuide( 'Gmail', 'https://postmansmtp.com/documentation/sockets-addons/gmail/', {
		figmaNode: '1963:22028',
	} ),
	office365_api: mailerGuide(
		'Microsoft 365',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-configure-post-smtp-with-office-365/',
		{ figmaNode: '1963:21866' }
	),
	amazon_ses_api: mailerGuide(
		'Amazon SES',
		'https://postmansmtp.com/documentation/sockets-addons/amazon-ses-pro/'
	),
	sendgrid_api: mailerGuide(
		'SendGrid',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-setup-sendgrid-with-post-smtp/'
	),
	mailgun_api: mailerGuide(
		'Mailgun',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-configure-post-smtp-with-mail-gun/'
	),
	cloudflare_email_api: mailerGuide( 'Cloudflare Email', DOCS_MAILER_GUIDE ),
	smtp: mailerGuide(
		'Other SMTP',
		'https://postmansmtp.com/documentation/sockets-addons/configure-post-smtp-with-other-smtp/'
	),
	zohomail_api: mailerGuide(
		'Zoho Mail',
		'https://postmansmtp.com/documentation/sockets-addons/zoho-with-post-smtp/'
	),
	postmark_api: mailerGuide(
		'Postmark',
		'https://postmansmtp.com/documentation/sockets-addons/postmark/'
	),
	sendinblue_api: mailerGuide(
		'Brevo',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-setup-sendinblue-aka-brevo-with-post-smtp/'
	),
	sendpulse_api: mailerGuide(
		'SendPulse',
		'https://postmansmtp.com/documentation/sockets-addons/configure-post-smtp-with-sendpulse/'
	),
	mailersend_api: mailerGuide(
		'MailerSend',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-setup-mailersend-with-post-smtp/'
	),
	smtp2go_api: mailerGuide(
		'SMTP2GO',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-setup-smtp2go-with-post-smtp/'
	),
	elasticemail_api: mailerGuide(
		'Elastic Email',
		'https://postmansmtp.com/documentation/sockets-addons/configure-post-smtp-with-elastic-email/'
	),
	sparkpost_api: mailerGuide(
		'SparkPost',
		'https://postmansmtp.com/documentation/sockets-addons/sparkpost/'
	),
	smtp_com_api: mailerGuide(
		'SMTP.com',
		'https://postmansmtp.com/docs/mailers/how-to-setup-smtp-com-with-post-smtp/'
	),
	maileroo_api: mailerGuide(
		'Maileroo',
		'https://postmansmtp.com/docs/mailers/how-to-setup-maileroo-with-post-smtp/'
	),
	emailit_api: mailerGuide(
		'Emailit',
		'https://postmansmtp.com/docs/mailers/emailit-with-post-smtp/'
	),
	mailtrap_api: mailerGuide(
		'Mailtrap',
		'https://postmansmtp.com/docs/mailers/how-to-setup-mailtrap-with-post-smtp/'
	),
	sweego_api: mailerGuide(
		'Sweego',
		'https://postmansmtp.com/docs/mailers/how-to-setup-sweego-with-post-smtp/'
	),
	resend_api: mailerGuide(
		'Resend',
		'https://postmansmtp.com/docs/mailers/how-to-setup-resend-with-post-smtp/'
	),
	mandrill_api: mailerGuide(
		'Mandrill',
		'https://postmansmtp.com/documentation/sockets-addons/how-to-setup-mandrill-with-post-smtp/'
	),
};

/**
 * @param {string|null} providerSlug
 * @return {{ setup: object, expert: object }|null}
 */
export function mailerSidebarHelp( providerSlug ) {
	if ( ! providerSlug ) {
		return null;
	}

	const setup =
		MAILER_SETUP[ providerSlug ] ||
		setupCard(
			'Mailer Setup Guide',
			'Learn how to connect this mailer with Post SMTP.',
			DOCS_MAILER_GUIDE
		);

	return {
		setup,
		expert: { ...EXPERT_CARD },
	};
}