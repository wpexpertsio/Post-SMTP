jQuery( document ).ready( function(){

    enablePasswordDisplayOnEntry('sendora_api_key', 'toggleSendoraApiKey');

    var PostmanSendora = function() {

    }

    PostmanSendora.prototype.handleTransportChange = function( transportName ) {
        if ( transportName == 'sendora_api' ) {
            hide( 'div.transport_setting' );
            hide( 'div.authentication_setting' );
            show( 'div#sendora_settings' );
        }
    }

    PostmanSendora.prototype.handleConfigurationResponse = function( response ) {
        var transportName = response.configuration.transport_type;
        if ( transportName == 'sendora_api' ) {
            show( 'section.wizard_sendora' );
        } else {
            hide( 'section.wizard_sendora' );
        }
    }

    var transport = new PostmanSendora();
    transports.push( transport );

    var transportName = jQuery( 'select#input_transport_type' ).val();
    transport.handleTransportChange( transportName );

} )
