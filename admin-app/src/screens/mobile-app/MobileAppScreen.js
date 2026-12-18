import { useState } from '@wordpress/element';
import FormNotice from '../connections/components/FormNotice';
import badgeAppStore from '../../assets/mobile-app/badge-app-store.png';
import badgeGooglePlay from '../../assets/mobile-app/badge-google-play.png';
import MobileAppSidebar from './components/MobileAppSidebar';
import iconCopy from '../../assets/mobile-app/icon-copy.svg';
import iconPhone from '../../assets/mobile-app/icon-phone.svg';
import iconRegenerate from '../../assets/mobile-app/icon-regenerate.svg';
import iconConnectedSuccess from '../../assets/mobile-app/icon-connected-success.svg';
import iconCheckboxChecked from '../../assets/mobile-app/icon-checkbox-checked.svg';
import useMobileApp from './hooks/useMobileApp';

const MobileAppScreen = () => {
	const { bootstrapQuery, regenerateMutation, disconnectMutation, notificationsMutation } =
		useMobileApp();
	const [ notice, setNotice ] = useState( null );
	const [ copySecretLabel, setCopySecretLabel ] = useState( 'Copy' );
	const [ copyUrlLabel, setCopyUrlLabel ] = useState( 'Copy' );

	const data = bootstrapQuery.data;

	if ( bootstrapQuery.isLoading ) {
		return <p className="ps-v2-mobile-loading">Loading…</p>;
	}

	if ( bootstrapQuery.isError ) {
		return <FormNotice type="error" message="Could not load Mobile App settings." />;
	}

	const copyToClipboard = async ( text, setLabel ) => {
		if ( ! text ) {
			return;
		}
		try {
			await navigator.clipboard.writeText( text );
			setLabel( 'Copied' );
			window.setTimeout( () => setLabel( 'Copy' ), 2000 );
		} catch ( err ) {
			setNotice( { type: 'error', message: 'Could not copy to clipboard.' } );
		}
	};

	const handleCopySecret = () => copyToClipboard( data?.secret_key, setCopySecretLabel );

	const handleCopyConnectUrl = () => copyToClipboard( data?.connect_url, setCopyUrlLabel );

	const handleRegenerate = async () => {
		setNotice( null );
		try {
			const result = await regenerateMutation.mutateAsync();
			setNotice( {
				type: 'success',
				message: result?.message || 'QR code and key regenerated.',
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not regenerate QR code.',
			} );
		}
	};

	const handleDisconnect = async ( fcmToken ) => {
		setNotice( null );
		try {
			const result = await disconnectMutation.mutateAsync( fcmToken );
			setNotice( {
				type: result?.success ? 'success' : 'error',
				message: result?.message || 'Disconnect failed.',
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not disconnect device.',
			} );
		}
	};

	const handleToggleNotify = async ( device, checked ) => {
		const enabled = ( data?.devices || [] )
			.map( ( d ) => {
				if ( d.fcm_token === device.fcm_token ) {
					return checked ? d.fcm_token : null;
				}
				return d.enable_notification ? d.fcm_token : null;
			} )
			.filter( Boolean );

		try {
			await notificationsMutation.mutateAsync( enabled );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not save notification preference.',
			} );
		}
	};

	return (
		<div className="ps-v2-mobile-page" data-figma-node="672:9146">
			<FormNotice
				type={ notice?.type }
				message={ notice?.message }
				onDismiss={ () => setNotice( null ) }
			/>

			<div className="ps-v2-mobile-layout">
				<div className="ps-v2-mobile-main">
					<section className="ps-v2-mobile-card ps-v2-mobile-install" data-figma-node="675:19475">
						<div className="ps-v2-mobile-install__row">
							<div className="ps-v2-mobile-install__icon" aria-hidden="true">
								<img src={ iconPhone } alt="" width="20" height="26" />
							</div>
							<div className="ps-v2-mobile-install__text">
								<h2 className="ps-v2-mobile-install__title">Install the app</h2>
								<p className="ps-v2-mobile-install__lead">Get Post SMTP on your phone.</p>
							</div>
							<div className="ps-v2-mobile-install__stores">
								<a
									href={ data?.store_links?.google_play }
									target="_blank"
									rel="noreferrer"
									className="ps-v2-mobile-store-badge"
								>
									<img src={ badgeGooglePlay } alt="Get it on Google Play" height="40" />
								</a>
								<a
									href={ data?.store_links?.app_store }
									target="_blank"
									rel="noreferrer"
									className="ps-v2-mobile-store-badge"
								>
									<img src={ badgeAppStore } alt="Download on the App Store" height="40" />
								</a>
							</div>
						</div>
					</section>

					<section
						className={ `ps-v2-mobile-card ps-v2-mobile-connect${
							data?.is_connected ? ' ps-v2-mobile-connect--connected' : ''
						}` }
						data-figma-node={ data?.is_connected ? '1624:20622' : '1624:20350' }
					>
						<h3
							className="ps-v2-mobile-connect__title"
							data-figma-node={ data?.is_connected ? '1624:20624' : '1624:20393' }
						>
							Connect with QR
						</h3>

						{ data?.qr_error && ! data?.is_connected && (
							<p className="ps-v2-mobile-connect__error">{ data.qr_error }</p>
						) }

						{ data?.is_connected ? (
							<div className="ps-v2-mobile-connect__row" data-figma-node="1624:20625">
								<div
									className="ps-v2-mobile-connect__qr ps-v2-mobile-connect__qr--inactive"
									data-figma-node="2275:20942"
									aria-hidden="true"
								>
									{ data?.qr ? (
										<div className="ps-v2-mobile-connect__qr-fade-wrap">
											<img
												src={ data.qr }
												alt=""
												width="269"
												height="269"
												className="ps-v2-mobile-connect__qr-faded"
											/>
										</div>
									) : null }
								</div>

								<div className="ps-v2-mobile-connect__details ps-v2-mobile-connect__details--connected">
									{ ( data.devices || [] ).map( ( device ) => (
										<div
											key={ device.fcm_token }
											className="ps-v2-mobile-connected-device"
											data-figma-node="1624:20630"
										>
											<div
												className="ps-v2-mobile-connected-banner"
												data-figma-node="1624:20967"
											>
												<img
													src={ iconConnectedSuccess }
													alt=""
													width="20"
													height="20"
													className="ps-v2-mobile-connected-banner__icon"
												/>
												<div className="ps-v2-mobile-connected-banner__text">
													<p className="ps-v2-mobile-connected-banner__title">
														Connected to your device successfully!
													</p>
													<p className="ps-v2-mobile-connected-banner__device">
														{ device.device }
													</p>
												</div>
											</div>

											<label className="ps-v2-mobile-connected-notify">
												<input
													type="checkbox"
													className="ps-v2-mobile-connected-notify__input"
													checked={ Boolean( device.enable_notification ) }
													disabled={ notificationsMutation.isPending }
													onChange={ ( e ) =>
														handleToggleNotify( device, e.target.checked )
													}
												/>
												<span className="ps-v2-mobile-connected-notify__box" aria-hidden="true">
													{ device.enable_notification ? (
														<img
															src={ iconCheckboxChecked }
															alt=""
															width="16"
															height="16"
														/>
													) : null }
												</span>
												<span>Send Failed email notifications</span>
											</label>

											<button
												type="button"
												className="ps-v2-btn ps-v2-btn--primary ps-v2-mobile-disconnect-btn"
												disabled={ disconnectMutation.isPending }
												onClick={ () => handleDisconnect( device.fcm_token ) }
												data-figma-node="1624:20646"
											>
												{ disconnectMutation.isPending
													? 'Disconnecting…'
													: 'Disconnect your device' }
											</button>
										</div>
									) ) }
								</div>
							</div>
						) : (
							<div className="ps-v2-mobile-connect__row" data-figma-node="1624:20394">
								{ data?.qr ? (
									<div className="ps-v2-mobile-connect__qr" data-figma-node="1624:20397">
										<img
											src={ data.qr }
											alt="QR code to connect the Post SMTP mobile app"
											width="269"
											height="269"
										/>
									</div>
								) : null }

								<div className="ps-v2-mobile-connect__details" data-figma-node="1624:20399">
									<div className="ps-v2-mobile-connect__block" data-figma-node="1624:20400">
										<p className="ps-v2-mobile-connect__label">Scan this code in the app</p>
										<p className="ps-v2-mobile-connect__hint">
											Keep it private — anyone with it can connect.
										</p>
									</div>

									<div
										className="ps-v2-mobile-connect__block ps-v2-mobile-connect__block--field"
										data-figma-node="1624:20405"
									>
										<div className="ps-v2-mobile-connect__field-copy">
											<p className="ps-v2-mobile-connect__label">Secret Key</p>
											<p className="ps-v2-mobile-connect__hint">
												Paste this in the app if you can&apos;t scan the QR code.
											</p>
										</div>
										<div className="ps-v2-mobile-secret-row">
											<div className="ps-v2-mobile-secret-field">
												<code>{ data?.secret_key || '—' }</code>
											</div>
											<button
												type="button"
												className="ps-v2-mobile-copy-btn"
												onClick={ handleCopySecret }
												disabled={ ! data?.secret_key }
												aria-label="Copy secret key"
											>
												<img src={ iconCopy } alt="" width="38" height="38" />
												<span className="screen-reader-text">{ copySecretLabel }</span>
											</button>
										</div>
									</div>

									<div
										className="ps-v2-mobile-connect__block ps-v2-mobile-connect__block--field"
										data-figma-node="2265:20849"
									>
										<div className="ps-v2-mobile-connect__field-copy">
											<p className="ps-v2-mobile-connect__label">Connection URL</p>
											<p className="ps-v2-mobile-connect__hint">
												Paste this full link in the app when you don&apos;t need to enter
												your site URL separately.
											</p>
										</div>
										<div className="ps-v2-mobile-secret-row">
											<div className="ps-v2-mobile-secret-field ps-v2-mobile-secret-field--url">
												<code>{ data?.connect_url || '—' }</code>
											</div>
											<button
												type="button"
												className="ps-v2-mobile-copy-btn"
												onClick={ handleCopyConnectUrl }
												disabled={ ! data?.connect_url }
												aria-label="Copy connection URL"
											>
												<img src={ iconCopy } alt="" width="38" height="38" />
												<span className="screen-reader-text">{ copyUrlLabel }</span>
											</button>
										</div>
									</div>

									<button
										type="button"
										className="ps-v2-btn ps-v2-btn--primary ps-v2-mobile-regenerate-btn"
										disabled={ regenerateMutation.isPending || ! data?.gd_enabled }
										onClick={ handleRegenerate }
										data-figma-node="1624:20415"
									>
										<img src={ iconRegenerate } alt="" width="14" height="15" />
										{ regenerateMutation.isPending
											? 'Regenerating…'
											: 'Regenerate QR code & key' }
									</button>
								</div>
							</div>
						) }
					</section>
				</div>

				<aside className="ps-v2-mobile-aside" data-figma-node="1624:20421">
					<MobileAppSidebar qr={ data?.qr } isConnected={ data?.is_connected } />
				</aside>
			</div>
		</div>
	);
};

export default MobileAppScreen;
