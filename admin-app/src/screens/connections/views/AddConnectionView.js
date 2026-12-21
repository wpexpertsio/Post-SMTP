import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { useNavigate, Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import apiFetch from '../../../api/client';
import { getAdminUrls } from '../../../config/admin';
import useConnectionMutations from '../hooks/useConnectionMutations';
import MailerGrid from '../components/MailerGrid';
import ConfigureMailerForm from '../components/ConfigureMailerForm';
import { buildGmailOAuthSaveRow } from '../components/GmailConfigurePanel';
import { buildOffice365OAuthSaveRow } from '../components/Office365ConfigurePanel';
import FormNotice from '../components/FormNotice';
import useMailerCatalog from '../hooks/useMailerCatalog';
import ConnectionsChooseSidebar from '../components/ConnectionsChooseSidebar';
import iconChevronBack from '../../../assets/dashboard/connections/icon-chevron-back.svg';
import { normalizeConnectionSaveRow } from '../model/normalizeConnectionSaveRow';
import {
	mapConnectionSaveMessageToFieldErrors,
	scrollConnectionFormToTop,
	validateConnectionForm,
} from '../model/validateConnectionForm';

const urls = getAdminUrls();

const AddConnectionView = () => {
	const navigate = useNavigate();
	const [ searchParams ] = useSearchParams();
	const [ selectedProvider, setSelectedProvider ] = useState( null );
	const [ formValues, setFormValues ] = useState( {} );
	const [ notice, setNotice ] = useState( null );
	const [ fieldErrors, setFieldErrors ] = useState( {} );
	const configurePanelRef = useRef( null );

	const catalogQuery = useMailerCatalog();
	const { create } = useConnectionMutations();

	const providersQuery = useQuery( {
		queryKey: [ 'providers' ],
		queryFn: () => apiFetch( 'providers' ),
		enabled: Boolean( selectedProvider ),
	} );

	const items = catalogQuery.data?.items || [];
	const schema = selectedProvider ? providersQuery.data?.[ selectedProvider ] : null;
	const guideUrl = urls.docs || 'https://postmansmtp.com/documentation/';

	useEffect( () => {
		const preset = searchParams.get( 'provider' );
		if ( preset ) {
			setSelectedProvider( preset );
		}
	}, [ searchParams ] );

	useEffect( () => {
		if ( selectedProvider ) {
			setFormValues( { provider: selectedProvider } );
			setFieldErrors( {} );
		}
	}, [ selectedProvider ] );

	useEffect( () => {
		if ( ! selectedProvider || ! schema ) {
			return undefined;
		}

		const frame = window.requestAnimationFrame( () => {
			configurePanelRef.current?.scrollIntoView( {
				behavior: 'smooth',
				block: 'start',
			} );
		} );

		return () => window.cancelAnimationFrame( frame );
	}, [ selectedProvider, schema ] );

	const handleSelectMailer = useCallback( ( slug ) => {
		setSelectedProvider( slug );
	}, [] );

	const handleFormChange = ( next ) => {
		setFormValues( next );
		setFieldErrors( {} );
		setNotice( null );
	};

	const handleSave = async () => {
		setNotice( null );

		const validation = validateConnectionForm(
			schema,
			{ ...formValues, provider: selectedProvider },
			{ mode: 'create' }
		);
		if ( ! validation.valid ) {
			setFieldErrors( validation.errors );
			setNotice( { type: 'error', message: validation.summary } );
			scrollConnectionFormToTop();
			return;
		}

		setFieldErrors( {} );
		try {
			let payload = { ...formValues, provider: selectedProvider };
			if ( selectedProvider === 'gmail_api' ) {
				payload = buildGmailOAuthSaveRow( payload, selectedProvider );
			} else if ( selectedProvider === 'office365_api' ) {
				payload = buildOffice365OAuthSaveRow( payload, selectedProvider );
			}
			payload = normalizeConnectionSaveRow( payload );
			await create.mutateAsync( payload );
			navigate( '/connections', {
				replace: true,
				state: { connectionNotice: { type: 'success', message: 'Connection saved.' } },
			} );
		} catch ( err ) {
			const message = err?.message || 'Could not save connection.';
			const mapped = mapConnectionSaveMessageToFieldErrors( message );
			if ( Object.keys( mapped ).length > 0 ) {
				setFieldErrors( mapped );
			}
			setNotice( { type: 'error', message } );
			scrollConnectionFormToTop();
		}
	};

	return (
		<div className="ps-v2-conn-page" data-figma-node="672:5745">
			<FormNotice type={ notice?.type } message={ notice?.message } onDismiss={ () => setNotice( null ) } />

			<div
				className="ps-v2-conn-layout ps-v2-conn-layout--aligned-sidebar"
				data-figma-node="1310:16808"
			>
				<section className="ps-v2-conn-panel ps-v2-conn-panel--choose" data-figma-node="672:5748">
					<header className="ps-v2-conn-choose__head">
						<div className="ps-v2-conn-choose__intro">
							<h2 className="ps-v2-conn-panel__title">Choose a mailer</h2>
							<p className="ps-v2-conn-choose__guide">
								Not sure which one?{' '}
								<a href={ guideUrl } target="_blank" rel="noreferrer">
									Read the mailer guide
								</a>
							</p>
						</div>
						<Link to="/connections" className="ps-v2-conn-choose__back">
							<img src={ iconChevronBack } alt="" width="6" height="10" />
							Back to Connections
						</Link>
					</header>

					<MailerGrid
						items={ items }
						selectedSlug={ selectedProvider }
						onSelect={ handleSelectMailer }
					/>
				</section>

				<div
					className="ps-v2-conn-choose__aside ps-v2-conn-choose__aside--upper"
					data-figma-node="672:5901"
				>
					<ConnectionsChooseSidebar
						selectedProvider={ selectedProvider }
						part="upper"
						showActiveMailers
					/>
				</div>

				{ selectedProvider && schema && (
					<section
						ref={ configurePanelRef }
						className="ps-v2-conn-panel ps-v2-conn-panel--configure"
					>
						<div className="ps-v2-conn-choose__configure ps-v2-conn-choose__configure--figma">
							<ConfigureMailerForm
								schema={ schema }
								values={ formValues }
								onChange={ handleFormChange }
								provider={ selectedProvider }
								fieldErrors={ fieldErrors }
								onGrantError={ ( message ) =>
									setNotice( { type: 'error', message } )
								}
							/>
							<div className="ps-v2-conn-form-actions">
								<Link to="/connections" className="ps-v2-btn ps-v2-btn--ghost">Cancel</Link>
								<button
									type="button"
									className="ps-v2-btn ps-v2-btn--primary"
									disabled={ create.isPending }
									onClick={ handleSave }
								>
									{ create.isPending ? 'Saving…' : 'Save Changes' }
								</button>
							</div>
						</div>
					</section>
				) }

				{ selectedProvider && schema && (
					<div className="ps-v2-conn-choose__aside ps-v2-conn-choose__aside--lower">
						<ConnectionsChooseSidebar
							selectedProvider={ selectedProvider }
							part="lower"
						/>
					</div>
				) }
			</div>
		</div>
	);
};

export default AddConnectionView;
