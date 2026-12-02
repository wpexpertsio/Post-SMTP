import { useEffect, useMemo, useState } from '@wordpress/element';
import FormNotice from '../../connections/components/FormNotice';
import iconCopy from '../../../assets/tools/diagnostic-report/icon-copy.svg';
import iconDownload from '../../../assets/tools/diagnostic-report/icon-download.svg';
import iconNeedHelp from '../../../assets/tools/diagnostic-report/icon-need-help.svg';
import iconReport from '../../../assets/tools/diagnostic-report/icon-report.svg';
import iconRunAgain from '../../../assets/tools/diagnostic-report/icon-run-again.svg';
import iconSend from '../../../assets/tools/diagnostic-report/icon-send.svg';
import useDiagnosticReport from '../hooks/useDiagnosticReport';

const DiagnosticHeroIcon = ( { src, width, height } ) => (
	<div className="ps-v2-tools-panel__hero-icon" aria-hidden="true">
		<img src={ src } alt="" width={ width } height={ height } />
	</div>
);

const DiagnosticBtnIcon = ( { src, width, height, className } ) => (
	<img
		className={ className || 'ps-v2-tools-diagnostic__btn-icon' }
		src={ src }
		alt=""
		width={ width }
		height={ height }
		aria-hidden="true"
	/>
);

const buildPlainTextFromRows = ( reportRows ) =>
	reportRows.map( ( row ) => `${ row.label }: ${ row.value }` ).join( '\n' );

const resolveReportPlainText = ( text, reportRows ) => {
	const fromRows = buildPlainTextFromRows( reportRows );
	if ( text && String( text ).trim() ) {
		return String( text );
	}
	return fromRows;
};

const copyWithExecCommand = ( text ) => {
	const textarea = document.createElement( 'textarea' );
	textarea.value = text;
	textarea.setAttribute( 'readonly', '' );
	textarea.style.position = 'fixed';
	textarea.style.top = '0';
	textarea.style.left = '0';
	textarea.style.width = '2em';
	textarea.style.height = '2em';
	textarea.style.padding = '0';
	textarea.style.border = 'none';
	textarea.style.outline = 'none';
	textarea.style.boxShadow = 'none';
	textarea.style.background = 'transparent';
	textarea.style.opacity = '0';
	document.body.appendChild( textarea );
	textarea.focus();
	textarea.select();
	textarea.setSelectionRange( 0, text.length );
	const copied = document.execCommand( 'copy' );
	document.body.removeChild( textarea );
	return copied;
};

/**
 * On HTTP/local sites, clipboard API is unavailable or fails async and breaks the user-gesture chain for execCommand.
 */
const copyTextToClipboard = async ( text ) => {
	if ( ! text ) {
		return false;
	}

	const secure = typeof window !== 'undefined' && window.isSecureContext === true;
	if ( ! secure ) {
		try {
			return copyWithExecCommand( text );
		} catch {
			return false;
		}
	}

	if ( navigator.clipboard?.writeText ) {
		try {
			await navigator.clipboard.writeText( text );
			return true;
		} catch {
			// fall through (sync fallback while click gesture may still be valid)
		}
	}

	try {
		return copyWithExecCommand( text );
	} catch {
		return false;
	}
};

const DiagnosticReportPanel = () => {
	const { bootstrapQuery, runMutation, sendMutation } = useDiagnosticReport();
	const data = bootstrapQuery.data;

	const [ ticket, setTicket ] = useState( '' );
	const [ email, setEmail ] = useState( '' );
	const [ rows, setRows ] = useState( [] );
	const [ plainText, setPlainText ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ fieldErrors, setFieldErrors ] = useState( {} );

	useEffect( () => {
		if ( data?.defaults?.support_email && ! email ) {
			setEmail( data.defaults.support_email );
		}
	}, [ data?.defaults?.support_email, email ] );

	useEffect( () => {
		if ( data?.report?.rows?.length ) {
			setRows( data.report.rows );
			setPlainText( data.report.plain_text || '' );
		}
	}, [ data?.report ] );

	const generatedLabel = useMemo( () => {
		if ( ! data?.report?.generated_at ) {
			return '';
		}
		const ts = Date.parse( data.report.generated_at );
		if ( Number.isNaN( ts ) ) {
			return '';
		}
		return `Report generated ${ new Date( ts ).toLocaleString() }`;
	}, [ data?.report?.generated_at ] );

	const handleRun = async () => {
		setNotice( null );
		try {
			const result = await runMutation.mutateAsync();
			if ( result?.rows ) {
				setRows( result.rows );
				setPlainText( result.plain_text || '' );
			}
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not run the diagnostic report.',
			} );
		}
	};

	const handleCopy = async () => {
		const text = resolveReportPlainText( plainText, rows );
		if ( ! text ) {
			setNotice( { type: 'error', message: 'Run the report before copying.' } );
			return;
		}
		const copied = await copyTextToClipboard( text );
		if ( copied ) {
			setNotice( { type: 'success', message: 'Report copied to clipboard.' } );
		} else {
			setNotice( { type: 'error', message: 'Could not copy the report.' } );
		}
	};

	const handleDownload = () => {
		const text = resolveReportPlainText( plainText, rows );
		if ( ! text ) {
			setNotice( { type: 'error', message: 'Run the report before downloading.' } );
			return;
		}
		const blob = new Blob( [ text ], { type: 'text/plain;charset=utf-8' } );
		const url = URL.createObjectURL( blob );
		const link = document.createElement( 'a' );
		link.href = url;
		link.download = 'post-smtp-diagnostic-report.txt';
		link.click();
		URL.revokeObjectURL( url );
	};

	const validateSend = () => {
		const errors = {};
		if ( ! ticket.trim() ) {
			errors.ticket = 'Enter your ticket number or forum username.';
		}
		if ( ! email.trim() || ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email.trim() ) ) {
			errors.email = 'Enter a valid email address.';
		}
		if ( ! rows.length ) {
			errors.report = 'Run the diagnostic report first.';
		}
		setFieldErrors( errors );
		return Object.keys( errors ).length === 0;
	};

	const handleSend = async () => {
		setNotice( null );
		if ( ! validateSend() ) {
			setNotice( { type: 'error', message: 'Fix the highlighted fields before sending.' } );
			return;
		}

		try {
			const result = await sendMutation.mutateAsync( {
				ticket: ticket.trim(),
				email: email.trim(),
			} );
			setNotice( {
				type: result?.success ? 'success' : 'error',
				message:
					result?.message ||
					( result?.success ? data?.copy?.send_success : data?.copy?.send_error ),
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || data?.copy?.send_error || 'Send failed.',
			} );
		}
	};

	if ( bootstrapQuery.isLoading ) {
		return <p className="ps-v2-tools-loading">Loading…</p>;
	}

	if ( bootstrapQuery.isError ) {
		return <FormNotice type="error" message="Could not load Diagnostic Report." />;
	}

	return (
		<div className="ps-v2-tools-diagnostic" data-figma-node="672:8779">
			<section className="ps-v2-tools-diagnostic__help" data-figma-node="672:8780">
				<header className="ps-v2-tools-panel__hero" data-figma-node="672:8781">
					<DiagnosticHeroIcon src={ iconNeedHelp } width={ 21 } height={ 21 } />
					<div>
						<h2 className="ps-v2-tools-panel__title">Need help?</h2>
						<p className="ps-v2-tools-panel__lead">
							Email this report to support instead of posting it publicly.
						</p>
					</div>
				</header>

				<div className="ps-v2-tools-form-card ps-v2-tools-diagnostic__send-card" data-figma-node="672:8791">
					<div className="ps-v2-form-field">
						<div className="ps-v2-form-field__head">
							<span className="ps-v2-form-field__label">Ticket number / Forum username</span>
							<p className="ps-v2-form-field__hint">Helps support find your message.</p>
						</div>
						<input
							type="text"
							className="ps-v2-field-input"
							value={ ticket }
							onChange={ ( e ) => setTicket( e.target.value ) }
							placeholder="Placeholder"
							aria-invalid={ fieldErrors.ticket ? 'true' : undefined }
						/>
						{ fieldErrors.ticket && (
							<p className="ps-v2-field-error">{ fieldErrors.ticket }</p>
						) }
					</div>

					<div className="ps-v2-form-field">
						<div className="ps-v2-form-field__head">
							<span className="ps-v2-form-field__label">Send report to</span>
							<p className="ps-v2-form-field__hint">Defaults to Post SMTP support.</p>
						</div>
						<input
							type="email"
							className="ps-v2-field-input"
							value={ email }
							onChange={ ( e ) => setEmail( e.target.value ) }
							placeholder="Placeholder"
							aria-invalid={ fieldErrors.email ? 'true' : undefined }
						/>
						{ fieldErrors.email && (
							<p className="ps-v2-field-error">{ fieldErrors.email }</p>
						) }
					</div>

					{ fieldErrors.report && (
						<p className="ps-v2-field-error">{ fieldErrors.report }</p>
					) }

					<button
						type="button"
						className="ps-v2-btn ps-v2-tools-diagnostic__send-btn"
						onClick={ handleSend }
						disabled={ sendMutation.isPending }
						data-figma-node="672:8804"
					>
						<DiagnosticBtnIcon src={ iconSend } width={ 13 } height={ 12 } />
						{ sendMutation.isPending ? 'Sending…' : 'Send Diagnostic Report' }
					</button>
				</div>
			</section>

			<section className="ps-v2-tools-diagnostic__report" data-figma-node="672:8807">
				<header className="ps-v2-tools-panel__hero" data-figma-node="672:8808">
					<DiagnosticHeroIcon src={ iconReport } width={ 19 } height={ 19 } />
					<div>
						<h2 className="ps-v2-tools-panel__title">Diagnostic report</h2>
						<p className="ps-v2-tools-panel__lead">Details about your site for support.</p>
					</div>
				</header>

				<FormNotice
					type={ notice?.type }
					message={ notice?.message }
					onDismiss={ () => setNotice( null ) }
				/>

				<div
					className="ps-v2-tools-form-card ps-v2-tools-diagnostic__report-card"
					data-figma-node="672:8818"
				>
					<div className="ps-v2-tools-diagnostic__actions" data-figma-node="672:8819">
						<button
							type="button"
							className="ps-v2-btn ps-v2-btn--primary ps-v2-tools-diagnostic__primary-btn"
							onClick={ handleRun }
							disabled={ runMutation.isPending }
							data-figma-node="672:8820"
						>
							<DiagnosticBtnIcon src={ iconRunAgain } width={ 15 } height={ 13 } />
							{ runMutation.isPending ? 'Running…' : 'Run again' }
						</button>
						<button
							type="button"
							className="ps-v2-btn ps-v2-tools-diagnostic__outline-btn"
							onClick={ handleCopy }
							disabled={ ! resolveReportPlainText( plainText, rows ) }
							data-figma-node="672:8823"
						>
							<DiagnosticBtnIcon src={ iconCopy } width={ 14 } height={ 14 } />
							Copy report
						</button>
						<button
							type="button"
							className="ps-v2-btn ps-v2-tools-diagnostic__outline-btn"
							onClick={ handleDownload }
							disabled={ ! resolveReportPlainText( plainText, rows ) }
							data-figma-node="672:8826"
						>
							<DiagnosticBtnIcon src={ iconDownload } width={ 14 } height={ 14 } />
							Download
						</button>
					</div>

					{ generatedLabel && (
						<p className="ps-v2-tools-diagnostic__generated">{ generatedLabel }</p>
					) }

					{ ! rows.length && ! runMutation.isPending && (
						<p className="ps-v2-tools-diagnostic__empty">
							{ data?.copy?.empty_report ||
								'Run the diagnostic report to collect site details.' }
						</p>
					) }

					{ rows.length > 0 && (
						<div className="ps-v2-tools-diagnostic__table-wrap" data-figma-node="672:8831">
							<table className="ps-v2-tools-diagnostic__table">
								<thead>
									<tr>
										<th scope="col">Property</th>
										<th scope="col">VALUE</th>
									</tr>
								</thead>
								<tbody>
									{ rows.map( ( row ) => (
										<tr key={ row.label }>
											<th scope="row">{ row.label }</th>
											<td>{ row.value }</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
					) }
				</div>
			</section>
		</div>
	);
};

export default DiagnosticReportPanel;
