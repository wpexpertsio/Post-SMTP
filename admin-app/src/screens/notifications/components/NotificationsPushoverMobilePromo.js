import badgeAppStore from '../../../assets/mobile-app/badge-app-store.png';
import badgeGooglePlay from '../../../assets/mobile-app/badge-google-play.png';
import iconCheck from '../../../assets/mobile-app/icon-check.svg';
import sidebarDownloadQr from '../../../assets/mobile-app/sidebar-download-qr.png';
import scanArrow from '../../../assets/notifications/mobile-promo-scan-arrow.svg';
import useMobileApp from '../../mobile-app/hooks/useMobileApp';

const DEFAULT_STORE_LINKS = {
	google_play:
		'https://play.google.com/store/apps/details?id=com.postsmtp&referrer=utm_source%3Dplugin%26utm_medium%3Dsettings%26anid%3Dadmob',
	app_store:
		'https://apps.apple.com/us/app/post-smtp/id6473368559?utm_source=plugin&utm_medium=dashboard&utm_campaign=plugin',
};

const PROMO_FEATURES = [
	'Instant Email Failure Alerts',
	'Resend Failed Emails in One Tap',
	'View Email Logs & Error Details',
	'Manage Multiple WordPress Sites',
];

/**
 * Figma 1970:23849 — Pushover tab main-column mobile app promo.
 */
const NotificationsPushoverMobilePromo = () => {
	const { bootstrapQuery } = useMobileApp();
	const data = bootstrapQuery.data;
	const googlePlay = data?.store_links?.google_play || DEFAULT_STORE_LINKS.google_play;
	const appStore = data?.store_links?.app_store || DEFAULT_STORE_LINKS.app_store;

	return (
		<section className="ps-v2-notify-pushover-mobile" data-figma-node="1970:23849">
			<div className="ps-v2-notify-pushover-mobile__inner">
				<div className="ps-v2-notify-pushover-mobile__copy">
					<div className="ps-v2-notify-pushover-mobile__head">
						<h2 className="ps-v2-notify-pushover-mobile__title">Post SMTP Mobile App</h2>
						<p className="ps-v2-notify-pushover-mobile__lead">Manage Your WordPress Emails on the Go</p>
					</div>
					<ul className="ps-v2-notify-pushover-mobile__features">
						{ PROMO_FEATURES.map( ( item ) => (
							<li key={ item }>
								<img src={ iconCheck } alt="" width="14" height="14" aria-hidden="true" />
								<span>{ item }</span>
							</li>
						) ) }
					</ul>
				</div>
				<div className="ps-v2-notify-pushover-mobile__qr-col">
					<div className="ps-v2-notify-pushover-mobile__qr-wrap">
						<div className="ps-v2-notify-pushover-mobile__qr" data-figma-node="1970:23869">
							<img
								src={ sidebarDownloadQr }
								alt="QR code to download the Post SMTP app on Google Play"
								width="138"
								height="138"
							/>
						</div>
					</div>
					<div className="ps-v2-notify-pushover-mobile__stores" data-figma-node="1970:23871">
						<a href={ googlePlay } target="_blank" rel="noreferrer" className="ps-v2-notify-pushover-mobile__store">
							<img src={ badgeGooglePlay } alt="Get it on Google Play" width="72" height="24" />
						</a>
						<a href={ appStore } target="_blank" rel="noreferrer" className="ps-v2-notify-pushover-mobile__store">
							<img src={ badgeAppStore } alt="Download on the App Store" width="72" height="24" />
						</a>
					</div>
				</div>
			</div>
			<div className="ps-v2-notify-pushover-mobile__scan" aria-hidden="true" data-figma-node="1970:23922">
				<span className="ps-v2-notify-pushover-mobile__scan-label">Scan Now!</span>
				<img
					className="ps-v2-notify-pushover-mobile__scan-arrow"
					src={ scanArrow }
					alt=""
					width="87"
					height="40"
				/>
			</div>
		</section>
	);
};

export default NotificationsPushoverMobilePromo;