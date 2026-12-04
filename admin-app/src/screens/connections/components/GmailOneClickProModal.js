import { useEffect } from '@wordpress/element';
import { createPortal } from 'react-dom';
import { getAdminUrls } from '../../../config/admin';
import { gmailIcon, proCrownIcon } from '../../dashboard/components/v2/gmailBarAssets';

const GmailOneClickProModal = ( { open, onClose, upgradeUrl } ) => {
	const urls = getAdminUrls();
	const href = upgradeUrl || urls.pro || 'https://postmansmtp.com/pricing/';

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const onKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				onClose();
			}
		};
		const prevOverflow = document.body.style.overflow;
		document.body.style.overflow = 'hidden';
		document.addEventListener( 'keydown', onKeyDown );
		return () => {
			document.body.style.overflow = prevOverflow;
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ open, onClose ] );

	if ( ! open ) {
		return null;
	}

	return createPortal(
		<div
			className="ps-gmail-oneclick-modal-overlay"
			role="presentation"
			onClick={ onClose }
			data-figma-node="1967:23449"
		>
			<div
				className="ps-gmail-oneclick-modal"
				role="dialog"
				aria-modal="true"
				aria-labelledby="ps-gmail-oneclick-modal-title"
				onClick={ ( event ) => event.stopPropagation() }
			>
				<button
					type="button"
					className="ps-gmail-oneclick-modal__close"
					onClick={ onClose }
					aria-label="Close"
				>
					<svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true">
						<path
							d="M1 1l10 10M11 1L1 11"
							stroke="currentColor"
							strokeWidth="1.5"
							strokeLinecap="round"
						/>
					</svg>
				</button>
				<span className="ps-gmail-oneclick-modal__glow ps-gmail-oneclick-modal__glow--tl" aria-hidden="true" />
				<span className="ps-gmail-oneclick-modal__glow ps-gmail-oneclick-modal__glow--br" aria-hidden="true" />
				<div className="ps-gmail-oneclick-modal__content">
					<div className="ps-gmail-oneclick-modal__icon-wrap" aria-hidden="true">
						<img src={ gmailIcon } alt="" width="35" height="35" />
					</div>
					<div className="ps-gmail-oneclick-modal__copy">
						<h2 id="ps-gmail-oneclick-modal-title" className="ps-gmail-oneclick-modal__title">
							Unlock One-Click Gmail Setup
						</h2>
						<p className="ps-gmail-oneclick-modal__lead">
							Sign in with your Google account and let Post SMTP handle the rest.
						</p>
					</div>
					<a
						href={ href }
						className="ps-gmail-oneclick-modal__cta"
						target="_blank"
						rel="noreferrer"
					>
						<img src={ proCrownIcon } alt="" width="15" height="13" />
						Upgrade to Pro
					</a>
				</div>
			</div>
		</div>,
		document.body
	);
};

export default GmailOneClickProModal;