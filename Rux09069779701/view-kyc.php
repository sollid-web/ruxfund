<?php
include('../includes/server.php');
include('../includes/functions.php');
include 'includes/derfdssf.php';




$pagetitle = 'KYC Details';
$kycmain = filter_input(INPUT_GET, 'kyc', FILTER_VALIDATE_INT);
$kycdetails = $kycmain ? get_data($con, 'kyc', $kycmain) : false;
if (!$kycdetails) { http_response_code(404); exit('KYC record not found'); }
$pagetitle22 = htmlspecialchars((string)(get_data($con, 'users', 'id', $kycdetails['userid'])['username'] ?? 'User'), ENT_QUOTES, 'UTF-8');
$stat = ((int)$kycdetails['status'] === 1) ? 'Approved' : (((int)$kycdetails['status'] === 2) ? 'Rejected' : 'Pending');
$action = $_POST['kyc_action'] ?? '';
if ($action !== '') {
    require_csrf();
    $id = filter_input(INPUT_POST, 'kyc_id', FILTER_VALIDATE_INT);
    $row = $id ? get_data($con, 'kyc', $id) : false;
    if (!$row || !in_array($action, ['approve','reject'], true) || (int)$row['status'] !== 0) { http_response_code(400); exit('Invalid KYC action'); }
    $new_status = $action === 'approve' ? 1 : 2; $uid=(int)$row['userid'];
    if (!($con->pdo instanceof PDO)) { http_response_code(503); exit('Database unavailable'); }
    try { $con->pdo->beginTransaction();
        $q=$con->pdo->prepare('UPDATE kyc SET status=? WHERE id=? AND status=0'); $q->execute([$new_status,$id]);
        $q=$con->pdo->prepare('UPDATE users SET kyc=? WHERE id=?'); $q->execute([$new_status,$uid]);
        $con->pdo->commit();
        notification_enqueue_transactional($con, $new_status === 1 ? 'kyc.approved' : 'kyc.rejected', $uid, 'kyc', (int)$id, []);
    } catch (Throwable $e) { if ($con->pdo->inTransaction()) $con->pdo->rollBack(); error_log('KYC action failure event='.bin2hex(random_bytes(8))); http_response_code(500); exit('KYC action failed'); }
    $_SESSION['info']['info']='KYC status updated.'; redirect_and_exit('kyc.php');
}

?>

<!DOCTYPE html>
<html lang="en">
    <?php include 'includes/head.php';?>
    <body class="fixed-left">

        <!-- Begin page -->
        <div id="wrapper">

            <!-- Top Bar Start -->
            <?php include 'includes/header.php';?>
            <!-- Top Bar End -->

            <!-- ========== Left Sidebar Start ========== -->

            <?php include 'includes/side-bar.php';?>
            <!-- Left Sidebar End -->

            <!-- ============================================================== -->
            <!-- Start right Content here -->
            <!-- ============================================================== -->
            <div class="content-page">
                <!-- Start content -->
                <div class="content">
                    <div class="container-fluid">

                        <!-- Page-Title -->

<?php include 'includes/welcome.php';?>
                        <!-- Start Widget -->
                        <!--Widget-4 -->
                        <!-- End row-->
                        <div class="row">
                            <div class="col-xl-12">
                                <div class="card">
                                    <div class="card-header bg-primary">
                                        <h3 class="card-title text-white"><?php echo $pagetitle22;?> KYC Application</h3>
                                    </div>
                                    <div class="card-body">
                                        <h3><?php echo get_data($con, 'users', 'id', $kycdetails['userid'])['username'];?> KYC Application</h3>
    <div>
        <h6><small>User KYC Details</small></h6>
        <ul>
            <li>Name: <?php echo htmlspecialchars((string)$kycdetails['name'], ENT_QUOTES, 'UTF-8');?></li>
            <li>Email: <?php echo htmlspecialchars((string)$kycdetails['email'], ENT_QUOTES, 'UTF-8');?></li>
            <li>Phone: <?php echo htmlspecialchars((string)$kycdetails['phone'], ENT_QUOTES, 'UTF-8');?></li>
            <li>Address: <?php echo htmlspecialchars((string)$kycdetails['address'], ENT_QUOTES, 'UTF-8');?></li>
            <li>State: <?php echo htmlspecialchars((string)$kycdetails['state'], ENT_QUOTES, 'UTF-8');?></li>
            <li>Country: <?php echo htmlspecialchars((string)$kycdetails['country'], ENT_QUOTES, 'UTF-8');?></li>
            <li>Kyc Status: <?php echo $stat;?></li>
        </ul>
        <h4>ID Card</h4>
        <div class="image-area mt-4"><img  src="../user/kycimages/<?php echo $kycdetails['userid'];?>/<?php echo $kycdetails['image'];?>" alt="" class="img-fluid rounded shadow-sm mx-auto d-block"></div>
    </div>

                                    </div><!-- card-body -->
                                    <div class="col-md-12 text-center">
            <form method="post" style="display:inline"><?php echo csrf_field();?><input type="hidden" name="kyc_id" value="<?php echo (int)$kycdetails['id'];?>"><button name="kyc_action" value="approve" class="btn btn-success text-white btn-md rounded-0 mb-4">Approve</button></form>
                      <form method="post" style="display:inline"><?php echo csrf_field();?><input type="hidden" name="kyc_id" value="<?php echo (int)$kycdetails['id'];?>"><button name="kyc_action" value="reject" style="background-color: red;" class="btn btn-warning text-white btn-md rounded-0 mb-4">Reject</button></form>
                  </div>
                                </div> <!-- card -->
                            </div> <!-- end col -->
                        </div>
                    </div> <!-- container -->

                </div> <!-- content -->

                <?php include 'includes/footer.php';?>

            </div>
            <!-- ============================================================== -->
            <!-- End Right content here -->
            <!-- ============================================================== -->


            <!-- Right Sidebar -->

            <!-- /Right-bar -->

        </div>
        <!-- END wrapper -->

        <?php include 'includes/script.php';?>


    </body>
</html>
