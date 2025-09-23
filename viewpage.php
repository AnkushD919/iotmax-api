<?php

session_start();
header('Cache_control:private');
global $_SESSION;
$roleArray = $_SESSION['rolearray'];
$customerId = $_SESSION['customerId'];

$profileId = $_REQUEST['profileId'];

require_once __DIR__."/../include/global_inclusion.php";
require_once __DIR__."/../include/global_declaration.php";
require_once __DIR__."/../login/login.php";

use GlobalSessionManagement\DeviceManagement as DeviceManagementSession;
use GlobalConfiguration\DeviceManagement as DeviceManagementConfiguration;
use Login\Authentication as LoginAuthentication;

$lang = ($_SESSION['language']) ? ($_SESSION['language']) : "en";
$module = "device";
$submodule = "configuration";

$labelModem = Utils::getLabel($lang, $module, $submodule, "MODEM");
$labelsdwan = Utils::getLabel($lang, $module, $submodule, "SDWAN");
$labelsdwangateway = Utils::getLabel($lang, $module, $submodule, "SDWAN_GATEWAY");
$labelgateway = Utils::getLabel($lang, $module, $submodule,"GATEWAY");

$labelFirmWare = Utils::getLabel($lang, $module, $submodule,"firmware");
$labelMODEM_STATUS = Utils::getLabel($lang, $module, $submodule,"MODEM_STATUS");
$labelMODEM_INVENTORY = Utils::getLabel($lang, $module, $submodule,"MODEM_INVENTORY");
$labelMODEM_PORT = Utils::getLabel($lang, $module, $submodule,"MODEM_PORT");
$labelPATCH_HIS = Utils::getLabel($lang, $module, $submodule,"PATCH_HIS");
$labelSMS = Utils::getLabel($lang, $module, $submodule,"SMS");
$labelADMIN = Utils::getLabel($lang, $module, $submodule,"ADMIN");
$labelCUSTOMER = Utils::getLabel($lang, $module, $submodule,"CUSTOMER");
$labelACCOUNT = Utils::getLabel($lang, $module, $submodule,"ACCOUNT");
$labelADMIN = Utils::getLabel($lang, $module, $submodule,"ROUTING");
$labeldeviceTemp = Utils::getLabel($lang, $module, $submodule,"DEVICE_TEMPLATE");
$UNKNOWN_MODEM = Utils::getLabel($lang, $module, $submodule,"UNKNOWN_MODEM");
$labelSTATUS = Utils::getLabel($lang,$module,$submodule,"STATUS");
  $labelMONITOR = Utils::getLabel($lang,$module,$submodule,"MONITOR");
  $labelLicense = Utils::getLabel($lang,$module,$submodule,"LICENSE");
  $labelMODEM = Utils::getLabel($lang,$module,$submodule,"MODEM");


$listDevicesDataLink                               = Utils::getLink("device_management_controller.php", "device", "controller");
$editDeviceLink                                                         = Utils::getLink("edit_device.php", "device");
$generateLicenseLink                                            = Utils::getLink("generate_license.php", "device");


?>



<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
         <title>Device Management</title>

        <?php include __DIR__ . '/../login_styles.php'; ?>

        <!-- HTML5 shim and Respond.js for IE8 support of HTML5 elements and media queries -->
        <!-- WARNING: Respond.js doesn't work if you view the page via file:// -->
        <!--[if lt IE 9]>
          <script src="https://oss.maxcdn.com/html5shiv/3.7.2/html5shiv.min.js"></script>
          <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script>
        <![endif]-->
    </head>
    <body>

   <!--top bar start-->
        <div class="top-bar bg-primary"><!--by default top bar is dark, add .light-top-bar class to make it light-->
            <div class="container-fluid">
                <div class="row">
                    <div class="col-xs-6">
                        <a href="index.html" class="admin-logo">
                              <img height="50px" src="../float-admin-v1.1/dark-version/images/logo-index.png" alt="">
                        </a>
                        <div class="left-nav-toggle visible-xs visible-sm">
                            <a href="">
                                <i class="glyphicon glyphicon-menu-hamburger"></i>
                            </a>
                        </div><!--end nav toggle icon-->
                        <!--start search form-->
                                               <!--end search form-->
                    </div>
                    <div class="col-xs-6">
                        <ul class="list-inline top-right-nav">
                                                  <li class="dropdown avtar-dropdown">
                                <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                                    <img src="../float-admin-v1.1/dark-version/images/avtar-1.jpg" class="img-circle" width="30" alt="" style="height:42px;width:50px;">

                                </a>
                                <ul class="dropdown-menu top-dropdown">
                                    <li><a href="../logout.php"><i class="icon-logout"></i> Logout</a></li>
                                </ul>
                            </li>

                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- top bar end-->

        <!--left navigation start-->
        <?php require_once __DIR__."/../include/sidebar.php";?>
        <!--left navigation end-->

        <!--main content start-->
        <section class="main-content">

            <div class="page-header">
                <div class="row">
                    <div class="col-sm-6">
                        <h4>Gateway</h4>
                    </div>
                    <div class="col-sm-6 text-right">
                        <ol class="breadcrumb">
                            <li><a href="javascript: void(0);"><i class="fa fa-home"></i></a></li>
                            <li class="active" href="">Gateway</li>
                        </ol>
                    </div>
                </div>
            </div>
            <!--start page content-->

           <div class="row">

                 <div class="col-md-12">
                    <div class="panel panel-default collapsed">
                        <div class="panel-heading">
                                <center>
                                <h4>Device Information</h4>
                                </center>
                        </div>

<form role="form" method="POST" class="form-horizontal" id="device-configured-details-form">
                                <input type="hidden" name="action" value="configuredDeviceDetails">
                                <span  name="profileId" value="">
                                <div class="row-fluid">
                                        <div class="span6">
                                                <div class="col-md-12 margin-tb-10">
                                                    <h4>Configured Information</h4>
                                                </div>
                                    <div class="col-md-12 margin-tb-10">
                                        <table class="table table-striped">
                                            <tbody>
                                                <tr>
                                                    <td> MAC Address :</td>
                                                    <td><span id="macAddress"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> Device Id :</td>
                                                    <td><span id="configDeviceId"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Device Certificate MD5SUM:</td>
                                                    <td><span id="deviceCert"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> IMEI Number : </td>
                                                    <td><span id="configImei"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Mobile Number :</td>
                                                    <td><span id="configMobile"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> SIM Number : </td>
                                                    <td><span id="configSimNum"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Firmware Version :</td>
                                                    <td><span id="configFirmwareVersion"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> Serial Number :</td>
                                                    <td><span id="serialNumber"></span></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                  </div>
                                 <div class="col-md-6 margin-tb-10">
                                    <div class="col-md-6 margin-tb-10">
                                        <h4> Hardware Information </h4>
                                    </div>
                                    <!--div class="col-md-6 margin-tb-10"-->
                                        <table class="table table-striped">
                                          <tbody>
                                                 <tr>
                                                    <td> Firmware Version :</td>
                                                    <td><span id="firmwareVersion"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> SIM Number :</td>
                                                    <td><span id="simNo"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> Uptime :</td>
                                                    <td><span id="uptime"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> IMEI :</td>
                                                    <td><span id="imei"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> Mobile Number :</td>
                                                    <td><span id="mobileNo"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> Disk Free :</td>
                                                    <td><span id="diskFree"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Disk Used :</td>
                                                    <td><span id="diskUsed"></span></td>
                                                </tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                    <div class="col-md-6 margin-tb-10">
                                        <h4> Network Information </h4>
                                    </div>
                                    <!--div class="col-md-6 margin-tb-10"-->
                                        <table class="table table-striped">
                                          <tbody>

                                                 <tr>
                                                    <td> Default WAN :</td>
                                                    <td><span id="defaultWan"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> IP Address WAN :</td>
                                                    <td><span id="ipAddress"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Default Network :</td>
                                                    <td><span id="defaultNetwork"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> VPN Service :</td>
                                                    <td><span id="enableVpn"></span></td>
                                                </tr>
                                                 <tr>
                                                    <td> VPN Server :</td>
                                                    <td><span id="vpnServer"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> Vpn IP Address :</td>
                                                    <td><span id="vpnIpAddress"></span></td>
                                                </tr>
                                                <tr>
                                                    <td> VPN Port :</td>
                                                    <td><span id="vpnPort"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-12 margin-tb-10">
                                <div class="col-md-12 margin-tb-10 panel-heading">
                                        <center><h4>Port Configuration</h4></center>
                                </div>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> RS232 A </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="rs232AId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="rs232ADeviceNo"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Make :</td>
                                                        <td><span id="rs232AMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="rs232AModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Type :</td>
                                                        <td><span id="rs232AType"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> RS232 B </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="rs232BId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="rs232BDeviceNo"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Make :</td>
                                                        <td><span id="rs232BMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="rs232BModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Type :</td>
                                                        <td><span id="rs232BType"></span></td>
                                                </tr>
                                                <tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> RS485 A </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="rs485AId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="rs485ADeviceNo"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Make:</td>
                                                        <td><span id="rs485AMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="rs485AModel"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Type :</td>
                                                        <td><span id="rs485AType"></span></td>
                                                </tr>
                                                <tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> RS485 B </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="rs485BId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="rs485BDeviceNo"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Make :</td>
                                                        <td><span id="rs485BMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="rs485BModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Type :</td>
                                                        <td><span id="rs485BType"></span></td>
                                                </tr>


                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> LAN A </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="lanAId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="lanADeviceNo"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Make :</td>
                                                        <td><span id="lanAMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="lanAModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Type :</td>
                                                        <td><span id="lanAType"></span></td>
                                                </tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> LAN B </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Status :</td>
                                                        <td><span id="lanBId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device No. :</td>
                                                        <td><span id="lanBDeviceNo"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Make :</td>
                                                        <td><span id="lanBMake"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Model :</td>
                                                        <td><span id="lanBModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Type :</td>
                                                        <td><span id="lanBType"></span></td>
                                                </tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-12 margin-tb-10">
                                <div class="col-md-12 margin-tb-10 panel-heading">
                                        <center><h4> Network Configuration</h4></center>
                                </div>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> Wifi A </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Wifi A Name :</td>
                                                        <td><span id="wifiAName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi A Security :</td>
                                                        <td><span id="wifiASecurity"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi A WPA2Key :</td>
                                                        <td><span id="wifiAWpa2Key"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi A Whitelist :</td>
                                                        <td><span id="wifiAWhitelist"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi A Blacklist :</td>
                                                        <td><span id="wifiABlacklist"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> Wifi B </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Wifi B Name :</td>
                                                        <td><span id="wifiBName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi B Security :</td>
                                                        <td><span id="wifiBSecurity"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi B WPA2Key :</td>
                                                        <td><span id="wifiBWpa2Key"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi B Whitelist :</td>
                                                        <td><span id="wifiBWhitelist"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi B Blacklist :</td>
                                                        <td><span id="wifiBBlacklist"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> Wifi C </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Wifi C Name :</td>
                                                        <td><span id="wifiCName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi C Security :</td>
                                                        <td><span id="wifiCSecurity"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi C WPA2Key :</td>
                                                        <td><span id="wifiCWpa2Key"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi C Whitelist :</td>
                                                        <td><span id="wifiCWhitelist"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi C Blacklist :</td>
                                                        <td><span id="wifiCBlacklist"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h5> Wifi D </h5>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Wifi D Name :</td>
                                                        <td><span id="wifiDName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi D Security :</td>
                                                        <td><span id="wifiDSecurity"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi D WPA2Key :</td>
                                                        <td><span id="wifiDWpa2Key"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi D Whitelist :</td>
                                                        <td><span id="wifiDWhitelist"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Wifi D Blacklist :</td>
                                                        <td><span id="wifiDBlacklist"></span></td>
                                                </tr>
                                         </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h4>Modem Configuration</h4>
                                </div>
                                <table class="table table-striped">
                                        <tbody>

                                                 <tr>
                                                        <td> Service Id :</td>
                                                        <td><span id="serviceId"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Upload Interval :</td>
                                                        <td><span id="uploadInterval"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Poll Interval :</td>
                                                        <td><span id="pollInterval"></span></td>
                                                </tr>
                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                               <div class="col-md-6 margin-tb-10">
                                       <h4>Geoloc Information</h4>
                                </div>
                                <table class="table table-striped">
                                        <tbody>
                                                <tr>
                                                        <td> Latitude :</td>
                                                        <td><span id="lat"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Longitude :</td>
                                                        <td><span id="lng"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Accuracy :</td>
                                                        <td><span id="accuracy"></span></td>
                                                </tr>

                                        </tbody>
                                </table>
                        </div>
                        <div class="col-md-6 margin-tb-10">
                                <div class="col-md-6 margin-tb-10">
                                        <h4> Other Device Related Information</h4>
                                </div>
                                <table class="table table-striped">
                                        <tbody>

                                                <tr>
                                                        <td> Location Name :</td>
                                                        <td><span id="locationName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Customer Name : </td>
                                                        <td><span id="customerName"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Device Model :</td>
                                                        <td><span id="deviceModel"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Created Date :</td>
                                                        <td><span id="createdDate"></span></td>
                                                </tr>
                                                 <tr>
                                                        <td> Last CheckIn :</td>
                                                        <td><span id="lastCheckin"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Country :</td>
                                                        <td><span id="country"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> State :</td>
                                                        <td><span id="state"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> City :</td>
                                                        <td><span id="city"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Customer Id :</td>
                                                        <td><span id="customerId"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Reboot :</td>
                                                        <td><span id="reboot"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Script :</td>
                                                        <td><span id="script"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Script Path :</td>
                                                        <td><span id="scriptPath"></span></td>
                                                </tr>
                                                <tr>
                                                        <td> Checkin Time :</td>
                                                        <td><span id="checkinTime"></span></td>
                                                </tr>

                                        </tbody>
                                </table>
                        </div>


                       </div>
                 </div>
           </div>

    </form>
                </div>
            </div>
        </div>



            <!--Start footer-->
            <footer class="footer">
              <span><?php require_once INCLUDE_DIR . "/footer.php"; ?></span>
            </footer>
            <!--end footer-->

        </section>
        <!--end main content-->



        <!--Common plugins-->
 <?php include __DIR__ . '/../core_plugins.php'; ?>
 <?php include __DIR__ . '/../include/core_plugins.php'; ?>

 <?php include __DIR__ . '/add_device.php'; ?>
 <?php include __DIR__ . '/edit_device.php'; ?>
 <?php include __DIR__ . '/device_configured_details.php'; ?>
 <?php include __DIR__ . '/send_sms.php'; ?>

          <!-- Page-Level Scripts -->
 <script>

    $(document).ready(function () {
  //$(document).on("load", ".view-configured-details", function () {
        var viewConfiguredForm = $("#device-configured-details-form");
                        var id = <?php echo $profileId ;?>;

                        //viewConfiguredForm.find("span[name=profileId]").val(id);
                        $.ajax({
                                url: "<?=$listDevicesDataLink?>",
                                data: {
                                        action: "getDeviceConfigurations1",
                                        profileId : id,
                                },
                                dataType: 'json',
                                method: 'POST',
                                success: function (response) {
                                        console.log(response);
                                    if (response.control.status == "1") {
                                                data = response.data;
                                                $.each(data, function (elementName, value) {
                                                if(value != null && value.length > 0){

                                                        viewConfiguredForm.find("span[id=" + elementName + "]").text(value);
                                                }
                                                else{
                                                        viewConfiguredForm.find("span[id=" + elementName + "]").text("-");
                                                }
                                                });
                                     }
                                }
                        });
                //});
});
 </script>
    </body>
</html>