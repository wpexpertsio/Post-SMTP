<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if( !class_exists( 'PostmanEmailQueryLog' ) ):
class PostmanEmailQueryLog {

    private $db = '';
    public $table = 'post_smtp_logs';
    public $meta_table = 'post_smtp_logmeta';
    private $query = ''; 
    private $columns = array();


    /**
     * The Construct PostmanEmailQueryLog
     * 
      * @since 2.5.0
     * @version 1.0.0
     */
    public function __construct() {

        global $wpdb;
        $this->db = $wpdb;
        $this->table = $this->db->prefix . $this->table;
        $this->meta_table = $this->db->prefix . $this->meta_table;

        
    }

    /**
     * Escaped logs table name for SQL fragments (WP 5.6-compatible; no %i placeholder).
     *
     * @return string
     */
    private function get_logs_table_sql() {
        return '`' . esc_sql( $this->table ) . '`';
    }

    /**
     * Escaped log meta table name for SQL fragments.
     *
     * @return string
     */
    private function get_logmeta_table_sql() {
        return '`' . esc_sql( $this->meta_table ) . '`';
    }


    /**
     * Get Logs
     * 
     * @param $args String
     * @since 2.5.0
     * @version 1.0.0
     */
    public function get_logs( $args = array() ) {

        /**
         * Filter the query arguments
         * 
         * @param $args Array
         * @since 2.5.0
         * @version 1.0.0
         */
        $args = apply_filters( 'post_smtp_get_logs_args', $args );

        $clause_for_date = empty( $args['search'] ) ? $this->query .= " WHERE" : $this->query .= " AND";

        $args['search_by'] = array(
            'original_subject',
            'success',
            'to_header'
        );

        if( !isset( $args['columns'] ) ) {

            $this->columns = array(
                'id',
                'original_subject',
                'to_header',
                'success',
                'time',
                'original_to'
            );

        }
        else {

            $this->columns = $args['columns'];

        }

        $this->columns = array_map( function( $column ) {
            return "pl.`{$column}`";
        }, $this->columns );

        $this->columns = implode( ',', $this->columns );

        /**
         * Filter the query columns
         * 
         * @param $query String
         * @param $args Array
         * @since 2.5.0
         * @version 1.0.0
         */
        $this->columns = apply_filters( 'post_smtp_get_logs_query_cols', $this->columns, $args );

        $this->query = "SELECT {$this->columns} FROM {$this->get_logs_table_sql()} AS pl";

        /**
         * Filter the query after the table name
         * 
         * @param $query String
         * @param $args Array
         * @since 2.5.0
         * @version 1.0.0
         */
        $this->query = apply_filters( 'post_smtp_get_logs_query_after_table', $this->query, $args );

        //Search
        if( !empty( $args['search'] ) ) {

            $this->query .= " WHERE";
            $counter = 1;

            foreach( $args['search_by'] as $key ) {
                
                $this->query .= $this->db->prepare( 
                    " {$key} LIKE %s", 
                    '%' . $this->db->esc_like( $args['search'] ) . '%' 
                );
                $this->query .= $counter != count( $args['search_by'] ) ? ' OR' : '';
                $counter++;

            }

        }

        //Date Filter :)
        if( isset( $args['from'] ) && !empty( $args['from'] ) ) {
                
            $this->query .= $this->db->prepare( 
                " {$clause_for_date} pl.`time` >= %d",
                $args['from']
            );

        }

        if( isset( $args['to'] ) && !empty( $args['to'] ) ) {

            $clause_for_date = strpos( $this->query, 'WHERE' ) !== FALSE ? ' AND' : ' WHERE';

            $this->query .= $this->db->prepare(
                " {$clause_for_date} pl.`time` <= %d",
                $args['to']
            );

        }

        // Status Filter
        $clause_for_status = '';
        if( isset( $args['status'] ) && !empty( $args['status'] ) ) {

            $clause_for_status = strpos( $this->query, 'WHERE' ) !== FALSE ? ' AND' : ' WHERE';
            
            if( $args['status'] == 'success' ) {
                // Include both regular success (success = 1) and fallback success entries
                $this->query .= "{$clause_for_status} (`success` = 1 OR `success` = 'Sent ( ** Fallback ** )' OR `success` LIKE '( ** Fallback ** )%') ";
            }
            elseif ( $args['status'] == 'failed' ) {    
                // Exclude successful entries (both regular and fallback)
                $this->query .= "{$clause_for_status} (`success` != 1 AND `success` != 'Sent ( ** Fallback ** )' AND `success` NOT LIKE '( ** Fallback ** )%' AND `success` != 'In Queue') ";
            }
            elseif ( $args['status'] == 'queued' ) {
                $this->query .= "{$clause_for_status} `success` = 'In Queue' ";
            }
            else {
    
                $this->query .= '';
    
            }

        }

        if ( isset( $args['mailer'] ) && ! empty( $args['mailer'] ) && 'all' !== $args['mailer'] ) {
            $clause_for_mailer = strpos( $this->query, 'WHERE' ) !== false ? ' AND' : ' WHERE';
            $this->query      .= $this->db->prepare(
                " {$clause_for_mailer} pl.`transport_uri` LIKE %s",
                '%' . $this->db->esc_like( $args['mailer'] ) . '%'
            );
        }

        if ( isset( $args['form'] ) && ! empty( $args['form'] ) && 'all' !== $args['form'] ) {
            $clause_for_form = strpos( $this->query, 'WHERE' ) !== false ? ' AND' : ' WHERE';
            $this->query    .= $this->db->prepare(
                " {$clause_for_form} pl.`event_type` = %s",
                $args['form']
            );
        }
		
		if( isset( $args['site_id'] ) && $args['site_id'] != -1 ) {

            $clause_for_site = ( empty( $args['search'] ) && strpos( $this->query, 'WHERE' ) === false ) ? " WHERE" : " AND";
			$site_id = sanitize_text_field( (string) $args['site_id'] );
            $this->query .= $this->db->prepare(
                " {$clause_for_site} lm.meta_value = %s",
                $site_id
            );

        }

        //Order By
        if( !empty( $args['order'] ) && !empty( $args['order_by'] ) ) {

            $orderby_sql = sanitize_sql_orderby( "`{$args['order_by']}` {$args['order']}" );

            //If no alias added, add one
            if( !strpos( $args['order_by'], '.' ) ) {
                    
                $orderby_sql = "pl.{$orderby_sql}";

            }
            
            $this->query .= " ORDER BY {$orderby_sql}";

        }

        //Lets say from 0 to 25
        if( isset( $args['start'] ) && isset( $args['end'] ) ) {
            
            $this->query .= $this->db->prepare(
                " LIMIT %d, %d",
                $args['start'],
                $args['end']
            );

        }
        
        return $this->db->get_results( $this->query );

    }


    /**
     * Get Filtered Rows Count
     * Total records, after filtering (i.e. the total number of records after filtering has been applied - not just the number of records being returned for this page of data).
     * 
     * @since 2.5.0
     * @version 1.0.0
     */
    public function get_filtered_rows_count() {

        $query = str_replace( $this->columns, 'COUNT(*) as count', $this->query );

        //Remove LIMIT clouse to use COUNT clouse properly 
        $query = substr( $query, 0, strpos( $query, "LIMIT" ) );

        return $this->db->get_results( $query );

    }


    /**
     * Gets Total Rows Count
     * Total records, before filtering (i.e. the total number of records in the database)
     * 
     * @since 2.5.0
     * @version 1.0.0
     */
    public function get_total_row_count() {

        return $this->db->get_results(
            "SELECT COUNT(*) as count FROM {$this->get_logs_table_sql()};"
        );

    }


    /**
     * Get Last Log ID
     * 
     * @since 2.5.0
     * @version 1.0.0
     */
    public function get_last_log_id() {

        $result = $this->db->get_results(
            "SELECT id FROM {$this->get_logs_table_sql()} ORDER BY id DESC LIMIT 1;"
        );

        return empty( $result ) ? false : $result[0]->id;

    }


    /**
     * Delete Logs
     * 
     * @param $ids Array
     * @since 2.5.0
     * @version 1.0.0
     */
    public function delete_logs( $ids = array() ) {
		
		$ids = implode( ',', $ids );	
		$ids_log = $ids == -1 ? '' : "WHERE id IN ({$ids});";
		$ids_meta_logs = $ids == -1 ? '' : "WHERE log_id IN ({$ids});";

		$this->db->query(
			"DELETE FROM {$this->get_logmeta_table_sql()} {$ids_meta_logs}"
		);
		
        return $this->db->query(
            "DELETE FROM {$this->get_logs_table_sql()} {$ids_log}"
        );
    }


    /**
     * Get All Logs
     * 
     * @param $ids Array
     * @since 2.5.0
     * @version 1.0.0
     */
    public function get_all_logs( $ids = array() ) {

        $ids = implode( ',', $ids );
        $ids = $ids == -1 ? '' : "WHERE id IN ({$ids});";

        return $this->db->get_results(
            "SELECT * FROM {$this->get_logs_table_sql()} {$ids}"
        );


    }


    /**
     * Get Log
     * 
     * @param $id Int
     * @param $columns Array
     * @since 2.5.0
     * @version 1.0.0
     */
	public function get_log( $id, $columns = array() ) {

        $allowed_columns = array(
            'id',
            'solution',
            'success',
            'from_header',
            'to_header',
            'cc_header',
            'bcc_header',
            'reply_to_header',
            'transport_uri',
            'original_to',
            'original_subject',
            'original_message',
            'original_headers',
            'session_transcript',
            'time',
        );        

		// Validate and sanitize columns.
		if ( empty( $columns ) || ! is_array( $columns ) ) {
			$columns_sql = '*';
		} else {
			$safe_columns = array_intersect( $columns, $allowed_columns );
			$columns_sql  = ! empty( $safe_columns ) ? implode( ', ', array_map( 'esc_sql', $safe_columns ) ) : '*';
		}

		$table = $this->get_logs_table_sql();

		$query = $this->db->prepare(
			"SELECT {$columns_sql} FROM {$table} WHERE id = %d",
			$id
		);

		return $this->db->get_row( $query, ARRAY_A );
	}



}
endif;