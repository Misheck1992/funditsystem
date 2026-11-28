<div class="main-content">
    <div class="page-header">
        <h2 class="header-title">All Loan Applications</h2>
        <div class="header-sub-title">
            <nav class="breadcrumb breadcrumb-dash">
                <a href="<?php echo base_url('Admin')?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a>
                <a class="breadcrumb-item" href="#">-</a>
                <span class="breadcrumb-item active">All loans Applied</span>
            </nav>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="border: thick #153505 solid;border-radius: 14px;">
            <div>
                <?php
                $products = get_all('loan_products');
                $officer = get_all('employees');

                ?>
                <form action="<?php echo base_url('loan/un_paid_loans') ?>" method="get">
<!--                    Product: <select name="product" id="" class="select2">-->
<!--                        <option value="All">All Products</option>-->
<!--                        --><?php
//
//                        foreach ($products as $product){
//                            ?>
<!--                            <option value="--><?php // echo $product->loan_product_id; ?><!--">--><?php //echo $product->product_name; ?><!--</option>-->
<!--                            --><?php
//                        }
//                        ?>
<!--                    </select> -->
Status: <select name="status" id="" class="select2">
                        <option value="All">All statuses</option>
                        <option value="fully_unpaid">Fully unpaid</option>

                    </select>
                    <input type="submit" value="filter" name="search"><input type="button" value="export excel" id="exportTableUnpaidloans" name="search">
                </form>
            </div>
            <br>
            <hr>
            <div style="overflow-y: auto"">
            <table  id="data-table" class="tableCss">
                <thead>
                <tr>

                    <th>#</th>
                    <th>Loan Number</th>
                    <th>Customer type</th>
                    <th>Loan Product</th>
                    <th>Loan Customer</th>
                    <th>Loan Date</th>
                    <th>Loan Principal</th>
                    <th>Loan Period</th>
                    <th>Period Type</th>
                    <th>Loan Interest</th>
                    <th>Loan Amount Total</th>


                    <th>Loan Status</th>
                    <th>Loan Added Date</th>
                    <th>Action</th>

                </tr>
                </thead>
                <tbody><?php
                $n = 1;

                foreach ($loan_data as $loan)
                {
                    $customer_name = 'Customer unavailable';
                    $preview_url = 'loan/view/';
                    if($loan->customer_type=='group'){
                        $group = $this->Groups_model->get_by_id($loan->loan_customer);

                        $customer_name = $group ? $group->group_name.'('.$group->group_code.')' : 'Customer unavailable';
                        $preview_url = "Customer_groups/members/";
                    }elseif($loan->customer_type=='individual'){
                        $indi = $this->Individual_customers_model->get_by_id($loan->loan_customer);
                        if(!empty($indi)) {
                            $customer_name = $indi->Firstname . ' ' . $indi->Lastname;
                            $preview_url = "Individual_customers/view/";
                        }
                    }
                    ?>
                    <tr>

                        <td><?php echo $n ?></td>
                        <td><?php echo $loan->loan_number ?></td>
                        <td><?php echo $loan->customer_type ?></td>
                        <td><?php

                            $produlp = $this->Loan_products_model->get_by_id($loan->loan_product);

                            echo htmlspecialchars($produlp->product_name ?? 'Product unavailable', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><a href="<?php echo base_url($preview_url).$loan->loan_customer?>"><?php echo htmlspecialchars($customer_name, ENT_QUOTES, 'UTF-8'); ?></a></td>
                        <!--			<td><a href="--><?php //echo base_url('individual_customers/view/').$loan->id?><!--"">--><?php //echo $loan->Firstname." ".$loan->Lastname?><!--</a></td>-->
                        <td><?php echo $loan->loan_date ?></td>
                        <td>ZMW <?php echo number_format($loan->loan_principal,2) ?></td>
                        <td><?php echo $loan->loan_period ?></td>
                        <td><?php echo $loan->period_type ?></td>
                        <td><?php echo $loan->loan_interest ?>%</td>
                        <td>ZMW <?php echo number_format($loan->loan_amount_total,2) ?></td>


                        <td><?php echo $loan->loan_status ?></td>
                        <td><?php echo $loan->loan_added_date ?></td>
                        <td><a href="<?php echo base_url('loan/view/').$loan->loan_id?>">View</a></td>

                    </tr>
                    <?php
                    $n ++;
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
