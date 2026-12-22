<?php

namespace KiriminAjaOfficial\Contracts;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Read model used by the Transactions admin list.
 */
interface TransactionListQueryInterface {
    /**
     * Fetch a filtered and paginated transaction list.
     *
     * @param array{key:string,month:string,status:string,cod:string,courier:string,print_status:string,delivery_type:string,awb:string,ka_order_id:string,order_number:string,customer:string,product:string,date_from:string,date_to:string,date_range_invalid:bool,pickup_from:string,pickup_to:string,pickup_range_invalid:bool,shipped_from:string,shipped_to:string,shipped_range_invalid:bool,finished_from:string,finished_to:string,finished_range_invalid:bool} $filters List filters. Payment and print status accept normalized comma-separated 0/1 values.
     * @param int $page Requested page.
     * @param int $items_per_page Page size.
     * @return array{results:array,total:int,page:int,items_per_page:int,total_pages:int}
     */
    public function getPage( array $filters, int $page, int $items_per_page ): array;

    /**
     * Get stable totals for the transaction status filter pills.
     *
     * @return array<string,int>
     */
    public function getStatusCounts(): array;

    /**
     * Get distinct courier codes present in shippable transactions.
     *
     * @return array<int,object>
     */
    public function getCouriers(): array;

    /**
     * Get the oldest shippable transaction creation date, if one exists.
     */
    public function getOldestCreatedAt(): ?string;
}
