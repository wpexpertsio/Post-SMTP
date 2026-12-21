import { useEffect, useState } from '@wordpress/element';
import FormNotice from '../../connections/components/FormNotice';
import chromeStepInstall from '../../../assets/notifications/chrome-step-install.svg';
import chromeStepCopyUid from '../../../assets/notifications/chrome-step-copy-uid.svg';
import chromeStepPaste from '../../../assets/notifications/chrome-step-paste.svg';
import chromeStepArrow from '../../../assets/notifications/chrome-step-arrow.svg';
import chromeAddExternal from '../../../assets/notifications/chrome-add-external.svg';
import { useNotificationMutations } from '../hooks/useNotifications';
import { iconTestSend } from '../notificationChannelAssets';
import MaskedSecretInput from '../../../components/MaskedSecretInput';
import { revealNotificationSecret } from '../../../api/secrets';
import { isMaskedSecretValue } from '../../../utils/maskedSecret';

const ChromeChannelPanel = ( { settings, onSaved } ) => {
	const [ enabled, setEnabled ] = useState( false );
	const [ notifyRetryLimit, setNotifyRetryLimit ] = useState( true );
	const [ uid, setUid ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const { saveChannel, testChannel } = useNotificationMutations();

	const extensionUrl =
		settings?.chrome_extension_url ||
		'https://chrome.google.com/webstore/detail/npklmbkpbknkmbohdbpikeidiaekjoch';

	useEffect( () => {
		setEnabled( Boolean( settings?.enabled ) );
		setUid( settings?.uid_masked || '' );
	}, [ settings ] );

	const hasUidCredential =
		Boolean( settings?.has_uid ) ||
		( uid.trim() !== '' && ! isMaskedSecretValue( uid ) );
	const canTest = enabled && hasUidCredential;

	const handleSave = async () => {
		setNotice( null );
		try {
			const result = await saveChannel.mutateAsync( {
				slug: 'chrome',
				payload: { enabled, uid },
			} );
			setNotice( { type: 'success', message: result?.message || 'Notification settings saved.' } );
			onSaved?.( result );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Could not save notification settings.' } );
		}
	};

	const handleTest = async () => {
		setNotice( null );
		try {
			const result = await testChannel.mutateAsync( { slug: 'chrome' } );
			setNotice( { type: 'success', message: result?.message || 'Test notification sent.' } );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Test notification failed.' } );
		}
	};

	return (
		<div className="ps-v2-notify-settings-card" data-figma-node="1072:43930">
			<FormNotice type={ notice?.type } message={ notice?.message } onDismiss={ () => setNotice( null ) } />

			<div className="ps-v2-notify-chrome-connect" data-figma-node="1971:24168">
				<p className="ps-v2-notify-chrome-connect__title">Connect your Chrome Extension</p>
				<div className="ps-v2-notify-chrome-connect__steps" data-figma-node="1971:24170">
					<div className="ps-v2-notify-chrome-connect__step">
						<span className="ps-v2-notify-chrome-connect__step-icon ps-v2-notify-chrome-connect__step-icon--install">
							<img src={ chromeStepInstall } alt="" width="16" height="16" />
						</span>
						<p>Install the Post SMTP Chrome extension</p>
					</div>
					<img
						className="ps-v2-notify-chrome-connect__arrow"
						src={ chromeStepArrow }
						alt=""
						width="15"
						height="20"
						aria-hidden="true"
					/>
					<div className="ps-v2-notify-chrome-connect__step">
						<span className="ps-v2-notify-chrome-connect__step-icon">
							<img src={ chromeStepCopyUid } alt="" width="30" height="30" />
						</span>
						<p>Open the extension and copy your UID</p>
					</div>
					<img
						className="ps-v2-notify-chrome-connect__arrow"
						src={ chromeStepArrow }
						alt=""
						width="15"
						height="20"
						aria-hidden="true"
					/>
					<div className="ps-v2-notify-chrome-connect__step">
						<span className="ps-v2-notify-chrome-connect__step-icon">
							<img src={ chromeStepPaste } alt="" width="30" height="30" />
						</span>
						<p>Enable the alerts below and paste the UID.</p>
					</div>
				</div>
				<a
					href={ extensionUrl }
					className="ps-v2-notify-chrome-connect__store"
					target="_blank"
					rel="noreferrer"
					data-figma-node="1971:24191"
				>
					<span>Add to Chrome</span>
					<img src={ chromeAddExternal } alt="" width="13" height="13" />
				</a>
			</div>

			<div className="ps-v2-notify-toggle-row" data-figma-node="1072:43931">
				<label className="ps-v2-notify-switch">
					<input
						type="checkbox"
						checked={ enabled }
						onChange={ ( e ) => setEnabled( e.target.checked ) }
					/>
					<span className="ps-v2-notify-switch__track" aria-hidden="true" />
				</label>
				<span className="ps-v2-notify-toggle-row__label">Enable Chrome alerts</span>
			</div>

			<div className="ps-v2-form-field ps-v2-notify-field" data-figma-node="1072:43946">
				<div className="ps-v2-notify-field__labels">
					<label htmlFor="ps-notify-chrome-uid" className="ps-v2-notify-field__label">
						Chrome UID
					</label>
					<p className="ps-v2-notify-field__hint">Paste the UID from the Post SMTP Chrome extension.</p>
				</div>
				<MaskedSecretInput
					id="ps-notify-chrome-uid"
					className="ps-v2-notify-field__input"
					value={ uid }
					alwaysMaskable={ Boolean( settings?.has_uid ) }
					onReveal={ () => revealNotificationSecret( 'chrome', 'uid' ) }
					onChange={ setUid }
				/>
			</div>

			<div className="ps-v2-notify-toggle-row ps-v2-notify-toggle-row--stacked" data-figma-node="1072:43951">
				<label className="ps-v2-notify-switch">
					<input
						type="checkbox"
						checked={ notifyRetryLimit }
						onChange={ ( e ) => setNotifyRetryLimit( e.target.checked ) }
					/>
					<span className="ps-v2-notify-switch__track" aria-hidden="true" />
				</label>
				<div className="ps-v2-notify-toggle-row__copy">
					<span className="ps-v2-notify-toggle-row__label">Notify when retry limit is reached</span>
					<p className="ps-v2-notify-toggle-row__desc">
						Receive an alert through Chrome Extension when an email delivery reaches the Maximum Retry
						Attempts and can no longer be delivered. Sent once per failed email.
					</p>
				</div>
			</div>

			<button
				type="button"
				className="ps-v2-notify-test-btn"
				data-figma-node="1072:43957"
				disabled={ ! canTest || testChannel.isPending }
				onClick={ handleTest }
			>
				<img src={ iconTestSend } alt="" width="13" height="12" />
				<span>{ testChannel.isPending ? 'Sending…' : 'Send test notification' }</span>
			</button>

			<div className="ps-v2-notify-settings-card__save" data-figma-node="1273:18725">
				<button
					type="button"
					className="ps-v2-btn ps-v2-btn--primary ps-v2-notify-save-btn"
					disabled={ saveChannel.isPending }
					onClick={ handleSave }
				>
					{ saveChannel.isPending ? 'Saving…' : 'Save Changes' }
				</button>
			</div>
		</div>
	);
};

export default ChromeChannelPanel;