import { Link } from 'react-router-dom';

const EMPTY_CONNECTION_BENEFITS = [
	'Connect Gmail, Microsoft 365, Amazon SES, SendGrid, and 20+ mailers.',
	'Improve email deliverability and reduce failed emails.',
	'Send a test email to verify your connection.',
	'Track delivery status and troubleshoot email failures with detailed logs.',
];

const ConnectionEmptyState = ( { mailerLocked = false } ) => (
	<div className="ps-v2-conn-empty-card" data-figma-node="1055:27790">
		<div className="ps-v2-conn-empty-card__visual" aria-hidden="true" data-figma-node="1061:43191" />
		<div className="ps-v2-conn-empty-card__body" data-figma-node="1061:43196">
			<div className="ps-v2-conn-empty-card__intro" data-figma-node="1061:43209">
				<h2 className="ps-v2-conn-empty-card__title" data-figma-node="1061:43192">
					Connect Your Mailer. Start Sending Emails.
				</h2>
				<p className="ps-v2-conn-empty-card__lead" data-figma-node="1061:43194">
					Hey! Looks like you haven&apos;t connected a mailer yet. Let&apos;s fix that! Connect Post
					SMTP to your preferred mailer and start delivering your website emails with confidence.
				</p>
			</div>
			<ul className="ps-v2-conn-empty-card__list" data-figma-node="1061:43197">
				{ EMPTY_CONNECTION_BENEFITS.map( ( line ) => (
					<li key={ line }>{ line }</li>
				) ) }
			</ul>
			{ ! mailerLocked && (
				<Link
					to="/connections/add"
					className="ps-v2-conn-add-btn ps-v2-conn-add-btn--inline"
					data-figma-node="1061:43216"
				>
					<span className="ps-v2-conn-add-btn__icon" aria-hidden="true">
						+
					</span>
					Add connection
				</Link>
			) }
		</div>
	</div>
);

export default ConnectionEmptyState;