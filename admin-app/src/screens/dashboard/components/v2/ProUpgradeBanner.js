import { getAdminUrls } from '../../../../config/admin';
import {
	arrowIcon,
	checkIcon,
	crownIcon,
	iconGoogle,
	iconMicrosoft,
	iconZoho,
	integrationAws,
	planeIllustration,
} from './proBannerAssets';

const FEATURES_LEFT = [
	{
		id: 'mailers',
		label: '20+ SMTP mailers',
		icons: true,
	},
	{ id: 'retries', label: 'Automatic Failed Email Retries' },
	{ id: 'alerts', label: 'Instant Failure Alerts' },
	{ id: 'open-tracking', label: 'Email Open Tracking' },
];

const FEATURES_RIGHT = [
	{ id: 'backup', label: 'Backup SMTP Connections' },
	{ id: 'one-click', label: 'One-Click Gmail & Microsoft 365 Setup' },
	{ id: 'logs', label: 'Advanced Email Logs & Reports' },
	{ id: 'quotas', label: 'Email Quota Scheduling' },
];

const IntegrationStack = () => (
	<div className="ps-v2-pro-banner__integrations" aria-hidden="true">
		<span className="ps-v2-pro-banner__int-icon ps-v2-pro-banner__int-icon--google">
			<img src={ iconGoogle } alt="" width="16" height="16" />
		</span>
		<span className="ps-v2-pro-banner__int-icon ps-v2-pro-banner__int-icon--aws">
			<img src={ integrationAws } alt="" width="14" height="14" />
		</span>
		<span className="ps-v2-pro-banner__int-icon ps-v2-pro-banner__int-icon--microsoft">
			<img src={ iconMicrosoft } alt="" width="14" height="14" />
		</span>
		<span className="ps-v2-pro-banner__int-icon ps-v2-pro-banner__int-icon--zoho">
			<img src={ iconZoho } alt="" width="23" height="8" />
		</span>
	</div>
);

const FeatureItem = ( { label, icons } ) => (
	<li
		className={
			icons
				? 'ps-v2-pro-banner__feature ps-v2-pro-banner__feature--integrations'
				: 'ps-v2-pro-banner__feature'
		}
	>
		<img className="ps-v2-pro-banner__check" src={ checkIcon } alt="" width="14" height="14" />
		{ icons ? (
			<span className="ps-v2-pro-banner__feature-text">
				<span className="ps-v2-pro-banner__feature-label">{ label }</span>
				<IntegrationStack />
			</span>
		) : (
			<span className="ps-v2-pro-banner__feature-label">{ label }</span>
		) }
	</li>
);

/**
 * Figma: Post-SMTP-Dashboard-Revamp — 932:12636 (white shell) + 932:12637 (blue inner)
 */
const ProUpgradeBanner = () => {
	const urls = getAdminUrls();

	return (
		<section className="ps-v2-pro-banner-shell" data-figma-node="932:12636">
		<div className="ps-v2-pro-banner" data-figma-node="932:12637">
			<img
				className="ps-v2-pro-banner__plane"
				src={ planeIllustration }
				alt=""
				width="194"
				height="200"
			/>

			<div className="ps-v2-pro-banner__content">
				<div className="ps-v2-pro-banner__intro">
					<h2>
						<span className="ps-v2-pro-banner__headline-line">
							Improve Your WordPress Email
						</span>
						<span className="ps-v2-pro-banner__headline-line">
							Delivery with Post SMTP Pro
						</span>
					</h2>
					<p>
						Unlock advanced email delivery, automatic retries, detailed email reports, one-click mailer
						setup, and powerful monitoring tools.
					</p>
				</div>

				<div className="ps-v2-pro-banner__features">
					<ul>
						{ FEATURES_LEFT.map( ( item ) => (
							<FeatureItem key={ item.id } label={ item.label } icons={ item.icons } />
						) ) }
					</ul>
					<ul>
						{ FEATURES_RIGHT.map( ( item ) => (
							<FeatureItem key={ item.id } label={ item.label } />
						) ) }
					</ul>
				</div>

				<div className="ps-v2-pro-banner__actions">
					<a href={ urls.pro } className="ps-v2-pro-banner__cta" target="_blank" rel="noreferrer">
						Get Post SMTP Pro
						<img src={ arrowIcon } alt="" width="14" height="10" />
					</a>
					<a href={ urls.pro } className="ps-v2-pro-banner__compare" target="_blank" rel="noreferrer">
						Compare Plans
					</a>
				</div>
			</div>

			<div className="ps-v2-pro-banner__pro-ribbon-wrap" aria-hidden="true">
				<div className="ps-v2-pro-banner__pro-ribbon-rotate">
					<div className="ps-v2-pro-banner__sash">
						<img className="ps-v2-pro-banner__sash-crown" src={ crownIcon } alt="" width="14" height="12" />
						<span>PRO FEATURES</span>
					</div>
				</div>
			</div>
		</div>
		</section>
	);
};

export default ProUpgradeBanner;
