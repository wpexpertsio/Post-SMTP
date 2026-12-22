import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { useNavigate, Link, useSearchParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import apiFetch from '../../../api/client';
import { getAdminUrls } from '../../../config/admin';
import useConnections from '../hooks/useConnections';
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

const parseConnectionIndex = ( raw ) => {
	if ( raw === undefined || raw === null || raw === '' ) {
		return null;
	}
	const id = parseInt( raw, 10 );
	return ! Number.isNaN( id ) && id >= 0 ? id : null;
};

const readAdminPhpConnectionId = () => {
	try {
		const params = new URLSearchParams( window.location.search );
		return parseConnectionIndex( params.get( 'connection_id' ) );
	} catch {
		return null;
	}
};

const AddConnectionView = () => {
	const navigate = useNavigate();
	const [ searchParams ] = useSearchParams();
	const [ selectedProvider, setSelectedProvider ] = useState( null );
	const [ formValues, setFormValues ] = useState( {} );
	const [ draftConnectionId, setDraftConnectionId ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ fieldErrors, setFieldErrors ] = useState( {} );
	const configurePanelRef = useRef( null );
	const selectedProviderRef = useRef( null );

	const queryClient = useQueryClient();
	const catalogQuery = useMailerCatalog();
	const connectionsQuery = useConnections();
	const { create, update } = useConnectionMutations();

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
		const params = new URLSearchParams( window.location.search );
		const msg = params.get( 'msg' );
		const success = params.get( 'success' );
		if ( msg ) {
			setNotice( {
				type: success === '1' ? 'success' : 'error',
				message: msg,
			} );
		}
		if ( success === '1' || msg ) {
			queryClient.invalidateQueries( { queryKey: [ 'connections' ] } );
		}
		const oauthTab = params.get( 'office365_connect_tab' );
		if ( oauthTab === 'manual' || oauthTab === 'one_click' ) {
			setFormValues( ( prev ) => ( {
				...prev,
				office365_connect_tab: oauthTab,
			} ) );
		}
		const gmailTab = params.get( 'gmail_connect_tab' );
		if ( gmailTab === 'manual' || gmailTab === 'one_click' ) {
			setFormValues( ( prev ) => ( {
				...prev,
				gmail_connect_tab: gmailTab,
			} ) );
		}
		const oauthConnectionId = readAdminPhpConnectionId();
		if ( null !== oauthConnectionId ) {
			setDraftConnectionId( oauthConnectionId );
		}
		if ( msg || oauthTab || gmailTab || null !== oauthConnectionId ) {
			params.delete( 'msg' );
			params.delete( 'success' );
			params.delete( 'office365_connect_tab' );
			params.delete( 'gmail_connect_tab' );
			params.delete( 'connection_id' );
			const query = params.toString();
			const clean =
				window.location.pathname +
				( query ? `?${ query }` : '' ) +
				window.location.hash;
			window.history.replaceState( null, '', clean );
		}
	}, [ queryClient ] );

	useEffect( () => {
		if ( null === draftConnectionId || ! connectionsQuery.data?.connections ) {
			return;
		}
		const connection = connectionsQuery.data.connections.find(
			( c ) => c.id === draftConnectionId
		);
		if ( ! connection ) {
			return;
		}
		if ( connection.provider && ! selectedProvider ) {
			setSelectedProvider( connection.provider );
		}
		setFormValues( ( prev ) => ( {
			...connection,
			...prev,
			provider: connection.provider || prev.provider,
			office365_connect_tab:
				prev.office365_connect_tab === 'one_click' ||
				prev.office365_connect_tab === 'manual'
					? prev.office365_connect_tab
					: connection.office365_connect_tab,
			gmail_connect_tab:
				prev.gmail_connect_tab === 'one_click' || prev.gmail_connect_tab === 'manual'
					? prev.gmail_connect_tab
					: connection.gmail_connect_tab,
		} ) );
	}, [ draftConnectionId, connectionsQuery.data, selectedProvider ] );

	useEffect( () => {
		if ( ! selectedProvider ) {
			return;
		}
		const prev = selectedProviderRef.current;
		selectedProviderRef.current = selectedProvider;
		if ( prev === selectedProvider ) {
			return;
		}
		if ( prev === null && null !== draftConnectionId ) {
			return;
		}
		setFormValues( { provider: selectedProvider } );
		setFieldErrors( {} );
		setDraftConnectionId( null );
	}, [ selectedProvider, draftConnectionId ] );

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
		if ( typeof next === 'function' ) {
			setFormValues( ( prev ) => {
				const merged = next( prev );
				const parsed = parseConnectionIndex( merged?.id );
				if ( null !== parsed ) {
					setDraftConnectionId( parsed );
				}
				return merged;
			} );
		} else {
			setFormValues( next );
			const parsed = parseConnectionIndex( next?.id );
			if ( null !== parsed ) {
				setDraftConnectionId( parsed );
			}
		}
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
			const saveIndex =
				draftConnectionId ?? parseConnectionIndex( formValues.id );
			if ( null !== saveIndex ) {
				await update.mutateAsync( { index: saveIndex, row: payload } );
			} else {
				await create.mutateAsync( payload );
			}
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
								connectionId={ draftConnectionId ?? formValues.id }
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
									disabled={ create.isPending || update.isPending }
									onClick={ handleSave }
								>
									{ create.isPending || update.isPending ? 'Saving…' : 'Save Changes' }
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