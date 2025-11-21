<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

////ini_set('display_errors', 1);
//ini_set('display_startup_errors', 1);
///error_reporting(E_ALL);

// Make sure composer autoload exists before requiring it to avoid a fatal 500 if missing
if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    // You can change this to error_log(...) or show a nicer message
    die('Missing vendor/autoload.php - run composer install or upload vendor directory');
}
require __DIR__ . '/vendor/autoload.php';





 function getAmount($money)

{
$money = $money ?? ''; // Default to an empty string if null
    $cleanString = preg_replace('/([^0-9\.,])/i', '', $money);

    $onlyNumbersString = preg_replace('/([^0-9])/i', '', $money);



    $separatorsCountToBeErased = strlen($cleanString) - strlen($onlyNumbersString) - 1;


$separatorsCountToBeErased = $separatorsCountToBeErased ?? '';


    $stringWithCommaOrDot = preg_replace('/([,\.])/', '', $cleanString, $separatorsCountToBeErased);


$stringWithCommaOrDot = $stringWithCommaOrDot ?? '';
    $removedThousendSeparator = preg_replace('/(\.|,)(?=[0-9]{3,}$)/', '',  $stringWithCommaOrDot);



    return (float) str_replace(',', '.', $removedThousendSeparator);

}

function money_format($nill, $amount) {
    $amount = $amount ?? 0; // Default to 0 if $amount is null
    $amount = (float) $amount; // Ensure $amount is a float
    $formattedAmount = '$' . number_format($amount, 2, '.', ',');
    return $formattedAmount;
}



function round_down($number, $precision = 3)

{

    $fig = (int) str_pad('1', $precision, '0');

    return (floor($number * $fig) / $fig);

}

function str_replace_json($search, $replace, $subject){
    return json_decode(str_replace($search, $replace, json_encode($subject)));
}

// Restored helper: converts holiday NAMES (e.g. 'new_years','thanksgiving') into actual dates for a given year.
function getHolidayDatesForYear($year, $selectedHolidays)
{
    $dates = [];

    foreach ((array)$selectedHolidays as $h) {
        switch ($h) {

            case 'new_years':
                $dates[] = sprintf('%04d-01-01', $year);
                break;

            case 'mlk':
            case 'mlk_day':
            case 'martin_luther_king':
                // Third Monday of January
                $d = new DateTime("$year-01-01");
                while ($d->format('N') != 1) $d->modify('+1 day'); // first Monday
                $d->modify('+2 weeks'); // third Monday
                $dates[] = $d->format('Y-m-d');
                break;

            case 'presidents':
            case 'washingtons_birthday':
            case 'presidents_day':
                // Third Monday of February
                $d = new DateTime("$year-02-01");
                while ($d->format('N') != 1) $d->modify('+1 day');
                $d->modify('+2 weeks');
                $dates[] = $d->format('Y-m-d');
                break;

            case 'memorial_day':
                // Last Monday of May
                $d = new DateTime("$year-05-31");
                while ($d->format('N') != 1) $d->modify('-1 day');
                $dates[] = $d->format('Y-m-d');
                break;

            case 'juneteenth':
                $dates[] = sprintf('%04d-06-19', $year);
                break;

            case 'fourth_july':
            case 'independence_day':
                $dates[] = sprintf('%04d-07-04', $year);
                break;

            case 'labor_day':
                // First Monday of September
                $d = new DateTime("$year-09-01");
                while ($d->format('N') != 1) $d->modify('+1 day');
                $dates[] = $d->format('Y-m-d');
                break;

            case 'columbus_day':
            case 'indigenous_day':
                // Second Monday of October
                $d = new DateTime("$year-10-01");
                while ($d->format('N') != 1) $d->modify('+1 day'); // first Monday
                $d->modify('+1 week'); // second Monday
                $dates[] = $d->format('Y-m-d');
                break;

            case 'veterans_day':
                $dates[] = sprintf('%04d-11-11', $year);
                break;

            case 'thanksgiving':
                // Fourth Thursday of November
                $d = new DateTime("$year-11-01");
                while ($d->format('N') != 4) $d->modify('+1 day'); // first Thursday
                $d->modify('+3 weeks'); // fourth Thursday
                $dates[] = $d->format('Y-m-d');
                break;

            case 'christmas':
                $dates[] = sprintf('%04d-12-25', $year);
                break;

            default:
                // allow legacy exact dates: 2025-11-26
                $maybe = trim((string)$h);

                // YYYY-MM-DD
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $maybe)) {
                    $dates[] = $maybe;
                }
                // MM-DD (assume same year)
                elseif (preg_match('/^\d{2}-\d{2}$/', $maybe)) {
                    $dates[] = $year . '-' . $maybe;
                }
                break;
        }
    }

    return array_values(array_unique($dates));
}


// Restored function: count working days between two dates (inclusive of start, exclusive of end as used originally).
// Working days are Monday (1) through Saturday (6) per original behavior; Sundays are non-working.
// $FirstDay and $LastDay accept any string DateTime constructor accepts (Y-m-d preferred).
// $holidayNames is an array of holiday name keys used in getHolidayDatesForYear (e.g. ['new_years','thanksgiving']).
function number_of_working_days($FirstDay, $LastDay, $holidayNames = [])
{
    // Normalize and create DateTime objects
    $from = new DateTime($FirstDay);
    $to   = new DateTime($LastDay);

    // Collect holiday dates for all years spanned between from and to
    $startYear = (int)$from->format('Y');
    $endYear   = (int)$to->format('Y');

    $holidayDates = [];
    for ($y = $startYear; $y <= $endYear; $y++) {
        $holidayDates = array_merge($holidayDates, getHolidayDatesForYear($y, $holidayNames));
    }
    // Normalize holiday dates to 'Y-m-d'
    $holidayDates = array_map(function($d){ return (new DateTime($d))->format('Y-m-d'); }, array_unique(array_filter($holidayDates)));

    // Working days array: Mon(1) .. Sat(6)
    $workingDays = [1,2,3,4,5,6];

    // DatePeriod is exclusive of the end; add 1 day to include $to if desired by caller (original code added +1 before creating period)
    $to->modify('+1 day');
    $period = new DatePeriod($from, new DateInterval('P1D'), $to);

    $count = 0;
    foreach ($period as $date) {
        $ymd = $date->format('Y-m-d');
        $dow = (int)$date->format('N'); // 1 (Mon) .. 7 (Sun)
        if (!in_array($dow, $workingDays, true)) {
            continue;
        }
        if (in_array($ymd, $holidayDates, true)) {
            continue;
        }
        $count++;
    }

    return $count;
}



//ini_set('display_errors', 1);
//error_reporting(E_ALL);

$DEBUG  = 0;  ///0 = off 1= on
$DEBUGPOSTFIELD = 'NUM'; //Name of post field to display

//////////////////EMAIL ALL INFO
$debugMode = $_POST['DEBUG'] ?? ''; // Line 19
if ($debugMode == 'DEBUG') {
    $message = ""; // Ensure $message is initialized

    foreach ($_POST as $key => $value) {
        $message .= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . ": \n" . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . "\n\n";
    }

    mail('noel.hanback@gmail.com', 'DEBUG INFO FROM SCOTT', $message);
}

///////////////////////
$ELRLABORSALES = $ELRLABORSALES ?? 0;  // Line 56
$ELRLABORDISCOUNT = $ELRLABORDISCOUNT ?? 0;  // Line 58
$ELRLABORHOURS = $ELRLABORHOURS ?? 1;  // Line 59, prevent division by zero
$CXIArray = $CXIArray ?? []; // Line 353, ensure it's an array
$BoardTotals = $BoardTotals ?? []; // Line 402, prevent null errors
$HEADER_HTML1 = $HEADER_HTML1 ?? ''; // Line 497
$CountAdvisor = $CountAdvisor ?? 0; // Line 2665
$StoreCPROCount = $StoreCPROCount ?? 0; // Line 2706
$STORECSINEEDED = $STORECSINEEDED ?? 0; // Line 2713
$TOTALCPROS = $TOTALCPROS ?? 1; // Lines 2769, 2780, 2790, prevent division by zero
$Newhoursperroarr = $Newhoursperroarr ?? []; // Line 2801
$StoreTotalWTSALES = 0;
$StoreTotalSales = 0;
$TOTALCPLABORSALES = 0;
$StoreAlignTotal = 0;
$StoreTotalSalesTrack = 0;
$TOTALCPLABORSALESTRACK = 0;
$StoreTotalWTTRACK = 0;
$STORECXISCORE = 0;
$StoreTotalTires = 0;
$TABLE = "";
$EMPNUM = '';
$Fontcolor = "#000000"; // Default to black
// Declare and initialize variables if they're not already set
if (!isset($CXINEEDS)) {
    $CXINEEDS = ''; // Or any appropriate default value
}

if (!isset($StoreTotalCP)) {
    $StoreTotalCP = 0; // Assuming this is a numeric value
}

if (!isset($CurrentScore)) {
    $CurrentScore = 0; // Assuming this is a numeric value
}

if (!isset($Needed)) {
    $Needed = 0; // Assuming this is a numeric value
}

if (!isset($CurrentCount)) {
    $CurrentCount = 0; // Assuming this is a numeric value
}

if (!isset($LASTADVISOR)) {
    $LASTADVISOR = ''; // Or any appropriate default value
}

if (!isset($AlignTrack)) {
    $AlignTrack = 0; // Assuming this is a numeric value
}

if (!isset($Tires)) {
    $Tires = 0; // Assuming this is a numeric value
}

if (!isset($TiresMinPer)) {
    $TiresMinPer = 0; // Assuming this is a numeric value
}

if (!isset($StoreTotalCPTrack)) {
    $StoreTotalCPTrack = 0; // Assuming this is a numeric value
}

if (!isset($StoreHRSRO)) {
    $StoreHRSRO = 0; // Assuming this is a numeric value
}

if (!isset($StoreROCount)) {
    $StoreROCount = 0; // Assuming this is a numeric value
}

if (!isset($StoreELR)) {
    $StoreELR = 0; // Assuming this is a numeric value
}

if (!isset($StoreAlignTotalTrack)) {
    $StoreAlignTotalTrack = 0; // Assuming this is a numeric value
}

if (!isset($StoreZakPen)) {
    $StoreZakPen = 0; // Assuming this is a numeric value
}

if (!isset($ZakTotal)) {
    $ZakTotal = 0; // Assuming this is a numeric value
}

if (!isset($StoreDiscounts)) {
    $StoreDiscounts = 0; // Assuming this is a numeric value
}

if (!isset($StoreTotalCPForecast)) {
    $StoreTotalCPForecast = 0; // Assuming this is a numeric value
}

if (!isset($StoreTotalForecast)) {
    $StoreTotalForecast = 0; // Assuming this is a numeric value
}

if (!isset($WTTrack)) {
    $WTTrack = 0; // Assuming this is a numeric value
}

// Ensure the indices exist in $Msg before accessing
if (!isset($Msg[$EMPNUM])) {
    $Msg[$EMPNUM] = ''; // Or any appropriate default value
}

// Ensure array keys are set for $BoardTotals, assuming they are numeric
if (!isset($BoardTotals[$EMPNUM])) {
    $BoardTotals[$EMPNUM] = []; // Or any appropriate default value
}

if (!isset($BoardTotals[1176])) {
    $BoardTotals[1176] = 0; // Assuming this is a numeric value
}

if (!isset($BoardTotals[1662])) {
    $BoardTotals[1662] = 0; // Assuming this is a numeric value
}
// Ensure array keys are initialized before accessing them
if (!isset($BoardTotals['SUBLET'])) {
    $BoardTotals['SUBLET'] = 0; // Default value, can be adjusted based on your needs
}

if (!isset($BoardTotals['STORECSI'])) {
    $BoardTotals['STORECSI'] = 0; // Default value, can be adjusted based on your needs
}

if (!isset($BoardTotals['STORECOUNT'])) {
    $BoardTotals['STORECOUNT'] = 0; // Default value, can be adjusted based on your needs
}

// Initialize missing array keys
$HOLIDAY_LIST = [];
$EMAIL = "";

// Check if these array keys exist before using them
if (!isset($HOLIDAY_LIST)) {
    $HOLIDAY_LIST = [];
}

$ZAKPOST = $_POST['ZAK'] ?? ''; // If 'ZAK' doesn't exist, assign an empty string

// Retrieve and sanitize input: Split the input by new lines if NUM is provided
$ELRCALC = isset($_POST['NUM']) && !empty(trim($_POST['NUM']))
    ? explode("\n", trim($_POST['NUM'])) // If 'NUM' is not empty, split by new lines
    : []; // If 'NUM' is not provided or empty, set an empty array

foreach ($ELRCALC as $LINE) {
    $LINE = preg_replace('/[A-Z]+/', '', $LINE);
    $LINE = str_replace(',', '', $LINE);
    $LINE = str_replace('-', '', $LINE);

    $ERLCALC_CONT = preg_split('/\s+/', $LINE);
    //labor is 3 8 is discount 10 is hours

    // Check if the key 2 exists in the array before trying to use it
    if (isset($ERLCALC_CONT[2])) {
        $ELRLABORSALES = $ELRLABORSALES + getAmount($ERLCALC_CONT[2]);
    } else {
        // Handle the case where the key 2 is not set, e.g., set $ELRLABORSALES to 0 or some default value
        $ELRLABORSALES = $ELRLABORSALES + 0; // or set to any other default value
    }
    // Check if key 7 exists in $ERLCALC_CONT before using it
    if (isset($ERLCALC_CONT[7])) {
        $ELRLABORDISCOUNT = $ELRLABORDISCOUNT + getAmount($ERLCALC_CONT[7]);
    } else {
        $ELRLABORDISCOUNT = $ELRLABORDISCOUNT + 0; // Add 0 or a default value if the key doesn't exist
    }

    // Check if key 9 exists in $ERLCALC_CONT before using it
    if (isset($ERLCALC_CONT[9])) {
        $ELRLABORHOURS = $ELRLABORHOURS + $ERLCALC_CONT[9];
    } else {
        $ELRLABORHOURS = $ELRLABORHOURS + 0; // Add 0 or a default value if the key doesn't exist
    }
}
// Check if labor hours are zero or null, and handle the case early
if ($ELRLABORHOURS === 0 || $ELRLABORHOURS === null) {
    // If labor hours are zero or null, set FINALELR to 0
    $FINALELR = 0;
} else {
    // Calculate the final ELR (Effective Labor Rate) if labor hours are valid
    $FINALELR = ($ELRLABORSALES - $ELRLABORDISCOUNT) / $ELRLABORHOURS;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['RAP'])) {
echo '
<style>
    /* Dark overlay */
    #grModalOverlay {
        position: fixed;
        top: 0; left: 0;
        width: 100%; height: 100%;
        background: rgba(0,0,0,0.75);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 9999;
    }

    /* Modal box */
    #grModalBox {
        position: relative;
        background: #111;
        color: #fff;
        width: 420px;
        padding: 60px 30px 25px 30px;
        border-left: 6px solid #E4002B;
        font-family: Roboto, sans-serif;
        border-radius: 6px;
        box-shadow: 0 0 18px rgba(228,0,43,0.45);
        text-transform: uppercase;
        letter-spacing: .5px;
        animation: grPop .25s ease-out;
    }

    /* Logo in top-right */
    #grLogo {
        position: absolute;
        top: 12px;
        right: 15px;
        width: 70px;
        opacity: 0.9;
    }

    /* Close button */
    #grCloseBtn {
        background: #E4002B;
        color: #fff;
        padding: 10px 20px;
        margin-top: 18px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: bold;
        letter-spacing: .8px;
        width: 100%;
        text-align: center;
        font-size: 14px;
    }
    #grCloseBtn:hover {
        background: #ff1c3c;
    }

    /* Pop animation */
    @keyframes grPop {
        0% { transform: scale(0.85); opacity: 0; }
        100% { transform: scale(1); opacity: 1; }
    }
</style>

<div id="grModalOverlay">
    <div id="grModalBox">

        <img id="grLogo" src="MenuCommanderLogoWB.png" alt="Menu Commander Logo">

        <span style="color:#E4002B; font-size:18px;">⚠ ERROR</span><br><br>

        <div style="text-align:center; font-size:16px; font-weight:600;">
            ONE OR MORE REQUIRED FIELDS WERE NOT FILLED IN.
        </div>

        <br>

        <span style="font-size:13px; color:#bbb;">
            Please complete all required inputs (CXI, RAP, etc.)
        </span>

        <button id="grCloseBtn" onclick="history.back();">
            CLOSE
        </button>
    </div>
</div>
';
} else {

    //get forecasts
    $servername = "localhost";
    $username   = "jlyne_shuttle";
    $password   = "s1stanley";
    $dbname     = "jlyne_Advisor_Commander";

    $sql = "SELECT * FROM `Scott_Board`";

    $conn = new mysqli($servername, $username, $password, $dbname);
    $result = $conn->query($sql); # Place the result into an array

    if ($result->num_rows > 0) { #Do we actually have anything in the aformentioned array?
        while ($row = $result->fetch_assoc()) { #Loop through any results
            $ROTRACKMIN = $row['RO_TRACK'];
            $ELRMIN = $row['ELR'];
            $AlignMin = $row['ALIGN'];
            $HRSROMIN = $row['HRSRO'];
            $ZAKMIN = $row['ZAK'];
            $CxiMin = $row['CXI'];
            $TiresMin = $row['TIRES'];

            // Load raw holiday field
            $rawHolidays = $row['HOLIDAYS'] ?? '';
            $rawHolidays = strtolower(trim($rawHolidays));

            // Ensure safe fallback
            $HOLIDAY_LIST = [];

            // Split CSV into parts
            $parts = array_filter(array_map('trim', explode(',', $rawHolidays)));

            foreach ($parts as $p) {
                // Already holiday names (new format)
                if (in_array($p, ['new_years', 'fourth_july', 'labor_day', 'thanksgiving', 'christmas'])) {
                    $HOLIDAY_LIST[] = $p;
                    continue;
                }

                // Legacy auto-detected date formats
                if (contains($p, '-01-01')) $HOLIDAY_LIST[] = 'new_years';
                elseif (contains($p, '-07-04')) $HOLIDAY_LIST[] = 'fourth_july';
                elseif (contains($p, '-12-25')) $HOLIDAY_LIST[] = 'christmas';
                // Thanksgiving (4th Thursday of November)
                elseif (contains($p, '-11-')) $HOLIDAY_LIST[] = 'thanksgiving';
                // Labor Day (1st Monday of Sept)
                elseif (contains($p, '-09-')) $HOLIDAY_LIST[] = 'labor_day';
            }

            // Remove duplicates
            $HOLIDAY_LIST = array_unique($HOLIDAY_LIST);

            // Force array
            if (!is_array($HOLIDAY_LIST)) {
                $HOLIDAY_LIST = [];
            }
        }
    }

    if ($DEBUG == 1) {
        print "step 2 complete.";
    }

    $GLOBALS['EMPNUM'] = '';
    $GLOBALS['NAME'] = '';

    //upload MPI File
    if (isset($_FILES["MPI"])) {
        $target_dir = "uploads/";
        $target_file = $target_dir . basename($_FILES["MPI"]["name"]);
        $uploadOk = 1;

        // Check file size
        if ($_FILES["MPI"]["size"] > 500000) {
            echo "Sorry, your file is too large.";
        }

        if ($uploadOk == 0) {
            //echo "Sorry, your file was not uploaded.";
        } else {
            if (move_uploaded_file($_FILES["MPI"]["tmp_name"], $target_file)) {
                if ($DEBUG == 1) {
                    print "step 3 complete.";
                }
                $file = file_get_contents($target_file, true);
                $MPIArray = explode("\n", $file);

                foreach ($MPIArray as $value) {
                    //should we pull data from this line?
                    $MPILine = explode(",", $value);
                    $MPIUsage = $MPILine[10] ?? '';
                    $MPIUsage = str_replace(' %', '', $MPIUsage);
                    $MPIGiven = $MPILine[19] ?? '';
                    $MPIGiven = str_replace(' %', '', $MPIGiven);

                    if (isset($MPILine[0]) && strpos($MPILine[0], "sage") !== false) {
                        $MPILINEDATA = str_replace('"', '', $MPILine[1] ?? '');
                        $MPILINEDATA = str_replace('-', '', $MPILINEDATA);
                        $line = explode(' ', $MPILINEDATA);
                        $MPILINEDATA = $line[0] ?? '';
                        $MPI[$MPILINEDATA]['Usage'] = $MPIUsage;
                        $MPI[$MPILINEDATA]['Given'] = $MPIGiven;
                    }
                }
            } else {
                //echo "Sorry!, there was an error uploading " . $_FILES["MPI"]["name"];
            }
        }

        if ($DEBUG == 1) {
            print "step 4 complete.";
        }
    }
    ///////////////////end mpi upload

    //upload CXi File
    if (isset($_FILES["CXI"])) {
        $target_dir = "uploads/";
        $target_file = $target_dir . basename($_FILES["CXI"]["name"]);
        $uploadOk = 1;

        // Check file size
        if ($_FILES["CXI"]["size"] > 500000) {
            //echo "Sorry, your file is too large.";
            // $uploadOk = 0;
        }

        if ($uploadOk == 0) {
            // echo "Sorry, your file was not uploaded.";
        } else {
            if (move_uploaded_file($_FILES["CXI"]["tmp_name"], $target_file)) {
                $CXIArray = array_map('str_getcsv', file($target_file));
            } else {
                //echo "Sorry, there was an error uploading " . $_FILES["CXI"]["name"];
            }
        }
    } // end cxi upload

    if ($DEBUG == 1) {
        print "step 5 complete.";
    }
    $EmailHeader = '';

    $EmailFooter = '  </table>

</div>

</body>

</html>';

    ///////////////////calculate CXI from the given file
    // Dynamically find columns in the uploaded CSV file
    $headerFound = false;
    $overallExperienceFound = false;

    foreach ($CXIArray as $rowIndex => $row) {
        if ($rowIndex === 0) { // Assuming the header is in the first row
            foreach ($row as $index => $header) {
                if (strcasecmp($header, 'Advisor ID') === 0) {
                    $advisorIdColumnIndex = $index;
                    $headerFound = true;
                }
                if (strcasecmp($header, 'Overall Experience (Service)') === 0) {
                    $overallExperienceColumnIndex = $index;
                    $overallExperienceFound = true;
                }
            }
        } else {
            // Process the data in each row
            if (!$headerFound || !$overallExperienceFound) {
                echo "Advisor ID or Overall Experience (Service) column not found in the CSV file!";
                break;
            }

            if (($row[$advisorIdColumnIndex] ?? '') == 'Advisor ID') {
                // Skip header row within file
                continue;
            }

            $advisorNum = $row[$advisorIdColumnIndex] ?? '';
            $overallExperience = $row[$overallExperienceColumnIndex] ?? 0;

            // Ensure $BoardTotals[$advisorNum] is an array before assigning values
            if (!isset($BoardTotals[$advisorNum]) || !is_array($BoardTotals[$advisorNum])) {
                $BoardTotals[$advisorNum] = []; // Initialize as an empty array
            }

            // Ensure 'CXI' key exists and has a numeric value
            if (!isset($BoardTotals[$advisorNum]['CXI'])) {
                $BoardTotals[$advisorNum]['CXI'] = 0; // Default value
            }

            if ($overallExperience == null) {
                $overallExperience = 0;
            }
            $BoardTotals[$advisorNum]['CXI'] = $overallExperience + $BoardTotals[$advisorNum]['CXI'];
            $BoardTotals[$advisorNum]['SurveyCount'] = ($BoardTotals[$advisorNum]['SurveyCount'] ?? 0) + 1;
            if ($overallExperience !== 0) {
                $BoardTotals['StoreTotalSurveys'] = ($BoardTotals['StoreTotalSurveys'] ?? 0) + 1;
                $BoardTotals['StoreTotalSurveyScore'] = ($BoardTotals['StoreTotalSurveyScore'] ?? 0) + $overallExperience;
            }

            $BoardTotals[$advisorNum]['CXIScore'] = number_format(($BoardTotals[$advisorNum]['CXI'] ?? 0) / ($BoardTotals[$advisorNum]['SurveyCount'] ?? 1), 2, '.', '');
        }
    }

    // Check and calculate store CXI score safely
    if (isset($BoardTotals['StoreTotalSurveyScore']) && isset($BoardTotals['StoreTotalSurveys']) && $BoardTotals['StoreTotalSurveys'] != 0) {
        $STORECXISCORE = $BoardTotals['StoreTotalSurveyScore'] / $BoardTotals['StoreTotalSurveys'];
        $STORECXISCORE = round_down($STORECXISCORE);
        $STORECXISCORE = round($STORECXISCORE, 1);
    } else {
        $STORECXISCORE = 0;
    }

    $sql = "SELECT * FROM `Scott_Advisors`";
    $conn = new mysqli($servername, $username, $password, $dbname);
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $ADVISOR[$row['ID']]['CPFORECAST'] = $row['CPFORECAST'];
            $ADVISOR[$row['ID']]['TOTALFORECAST'] = $row['TOTALFORECAST'];
            $ADVISOR['Name']['RANK'] = $row['RANK'];
        }
    }
    if ($DEBUG == 1) {
        print "step 7 complete.";
    }

    setlocale(LC_MONETARY, 'en_US.UTF-8');

    $WorkingDaysLeft = '';
    $WorkingDaysWorked = '';

    $FirstDayofMonth = new DateTime('first day of this month');
    $LastDayofMonth = new DateTime('last day of this month');
    $Today = new DateTime('today');

    $FirstDayofMonth = $FirstDayofMonth->format('Y-m-d');
    $LastDayofMonth = $LastDayofMonth->format('Y-m-d');
    $Today = $Today->format('Y-m-d');

    $TotalWorkingDaysUsed = number_of_working_days($FirstDayofMonth, $Today, $HOLIDAY_LIST);
    $TotalWorkingDaysUsed = $TotalWorkingDaysUsed - 1;

    $WorkingDaysLeft = number_of_working_days($Today, $LastDayofMonth, $HOLIDAY_LIST);
    $TotalWorkingLeft = number_of_working_days($Today, $LastDayofMonth, $HOLIDAY_LIST);
    $TotalWorkingDays = number_of_working_days($FirstDayofMonth, $LastDayofMonth, $HOLIDAY_LIST);

    $HEADER_HTML1 .= "Days worked = " . $TotalWorkingDaysUsed . "&nbsp;&nbsp;&nbsp;";
    $HEADER_HTML1 .= "Days left = " . $WorkingDaysLeft . "&nbsp;&nbsp;&nbsp;";
    $HEADER_HTML1 .= "Total Working days = " . $TotalWorkingDays . "<br><br><br>";

    echo $HEADER_HTML1;

    $storeProjectedGross = isset($_POST['STOREPROJECTEDGROSS']) ? floatval($_POST['STOREPROJECTEDGROSS']) : 0;

    if ($TotalWorkingDaysUsed != 0) {
        $STOREPROJECTEDGROSS = ($storeProjectedGross / $TotalWorkingDaysUsed) * $TotalWorkingDays;
    } else {
        $STOREPROJECTEDGROSS = 0; // Prevent division by zero
    }

    $RAPContent = $_POST['RAP'] ?? ''; // Fallback to an empty string if $_POST['RAP'] is not set
    $linesa = preg_grep(
        '/(RECAP TOTAL) ([A-Z]) ([0-9]+) ([0-9]+) ([0-9]+.?[0-9]+?) ([0-9]+.?[0-9]+?) /',
        explode("\n", $RAPContent)
    );

    foreach ($linesa as $linea) {
        $AdvisorLinea = explode(' ', $linea);
        if ($AdvisorLinea[0] == "RECAP" && $AdvisorLinea[2] == "C") {
            $STOREHOURSPER = $AdvisorLinea[6];
            $TOTALCPLABORSALES = $AdvisorLinea[7];
            if ($TotalWorkingDaysUsed > 0) {
                $TOTALCPLABORSALESTRACK = ($TOTALCPLABORSALES / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $TOTALCPLABORSALESTRACK = 0;
            }
        }
    }

    $RAPContent = $_POST['RAP'] ?? ''; // Ensure $RAPContent is always a string

    $lines = preg_grep(
        '/([0-9][0-9][0-9][0-9]?) ([A-Z]+\s?\-?[A-Z]+?) ([A-Z]) ([0-9]+) ([0-9].*) /',
        explode("\n", $RAPContent)
    );

    // Further processing of $lines if needed
    $lines = str_replace_json("PANTOJA C", "PANTOJA_CASTILLO", $lines);

    foreach ($lines as $line) {
        $AdvisorLine = explode(' ', $line);

        if ($DEBUG == 1) {
            print "step 8 complete.";
        }

        if ($AdvisorLine[2] !== "C" AND $AdvisorLine[2] !== "W" AND $AdvisorLine[2] !== "I") {
            if (($key = array_search($AdvisorLine[2], $AdvisorLine)) !== false) {
                unset($AdvisorLine[2]);
            }

            $array = array_values($AdvisorLine);
            $EMPNUM = $AdvisorLine[0];

            $Advisor['NUM'] = $AdvisorLine[0];
            $Name = $AdvisorLine[1];
            $Advisornames[] = $Name;
            $Type = $AdvisorLine[3];
            $RO = $AdvisorLine[4];
            $HRSSOLD = $AdvisorLine[6];
            $HRSRO = $AdvisorLine[7];
            $LABORSALE = $AdvisorLine[8];
            $LBRRO = $AdvisorLine[9];
            $PTSSALE = $AdvisorLine[10];
            $TOTSALES = $AdvisorLine[14];
            $DOLLARSPERRO = $AdvisorLine[15];
            $ELR = $AdvisorLine[16];
        } else {
            $array = array_values($AdvisorLine);
            $Advisor['NUM'] = $AdvisorLine[0];
            $EMPNUM = $AdvisorLine[0];
            $Name = $AdvisorLine[1];
            $Advisornames[] = $Name;
            $Type = $AdvisorLine[2];
            $RO = $AdvisorLine[3];
            $HRSSOLD = $AdvisorLine[5];
            $HRSRO = $AdvisorLine[6];
            $LABORSALE = $AdvisorLine[7];
            $LBRRO = $AdvisorLine[8];
            $PTSSALE = $AdvisorLine[9];
            $TOTSALES = $AdvisorLine[13];
            $DOLLARSPERRO = $AdvisorLine[14];
            $ELR = $AdvisorLine[15];
        }

        $NUMHRSRO = $HRSRO;

        if ($HRSRO < $HRSROMIN) {
            // Ensure that the key $EMPNUM exists in the $Msg array before appending the message
            if (!isset($Msg[$EMPNUM])) {
                $Msg[$EMPNUM] = '';  // Initialize it with an empty string or another default value
            }

            // Now you can safely append the message
            $Msg[$EMPNUM] .= "<br>Your CP hours per RO is low at $HRSRO hours per RO.";

            $HRSRO = "<font color='red'>" . $HRSRO . "</font>";
        } else {
            $HRSRO = "<font color='green'>" . $HRSRO . "</font>";
            if (!isset($Msg[$EMPNUM])) {
                $Msg[$EMPNUM] = ""; // Initialize the key with an empty string
            }
            $Msg[$EMPNUM] .= "<br>Your CP hours per RO is solid at $HRSRO hours per RO.";
        }
        if ($DEBUG == 1) {
            print "step 9 complete.";
        }
        //total sales needs to be everything

        //this is where we skip names
        $sql = "SELECT * FROM `Scott_NAMES`";
        $conn = new mysqli($servername, $username, $password, $dbname);
        $result = $conn->query($sql);

        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $NamesList = $row['NAMES'];
            }
            $name_array = explode(",", $NamesList);
        } else {
            $name_array = [];
        }

        if (in_array($Name, $name_array)) {
            continue;
        }
        if (in_array($EMPNUM, $name_array)) {
            continue;
        }
        if ($DEBUG == 1) {
            print "step 10 complete.";
        }
        // Check if $BoardTotals[$EMPNUM] exists and is an array, otherwise initialize it
        if (!isset($BoardTotals[$EMPNUM]) || !is_array($BoardTotals[$EMPNUM])) {
            $BoardTotals[$EMPNUM] = [];  // Initialize as an empty array if it doesn't exist
        }
        // Now you can safely assign the 'Name' value
        $BoardTotals[$EMPNUM]['Name'] = $Name;

        //total sales needs to be everything
        $GLOBALS['NAME'] = $Name;
        $GLOBALS[$Name]['EMPNUM'] = $EMPNUM;

        $BoardTotals[$EMPNUM][$Type]['RO'] = $RO;
        $ROS =  $RO;
        //$StoreROCount = $StoreROCount + $RO;
        $BoardTotals[$EMPNUM][$Type]['HRSRO'] = $HRSRO;
        $BoardTotals[$EMPNUM][$Type]['HRSSOLD'] = $HRSSOLD;
        $BoardTotals[$EMPNUM][$Type]['LABORSALE'] = $LABORSALE;
        $BoardTotals[$EMPNUM][$Type]['LBRRO'] = $LBRRO;
        $BoardTotals[$EMPNUM][$Type]['PTSSALE'] = $PTSSALE;
        $BoardTotals[$EMPNUM][$Type]['ELR'] = $ELR;
        $BoardTotals[$EMPNUM][$Type]['DOLLARSPERRO'] = $DOLLARSPERRO;

        if (!isset($BoardTotals[$EMPNUM]['CXIScore'])) {
            $BoardTotals[$EMPNUM]['CXIScore'] = 0; // Initialize the key with an empty string
        }

        if ($BoardTotals[$EMPNUM]['CXIScore'] > 4.59999999) {
            $BoardTotals[$EMPNUM]['CXINUMBER'] = $BoardTotals[$EMPNUM]['CXIScore'];
            $BoardTotals[$EMPNUM]['CXIScore'] = "<font color='green'>" . $BoardTotals[$EMPNUM]['CXIScore'] . "</font>";
            $Msg[$EMPNUM] .= "<br>Your CXi looks good at " . $BoardTotals[$EMPNUM]['CXIScore'] . ".";
        } else {
            $BoardTotals[$EMPNUM]['CXINUMBER'] = $BoardTotals[$EMPNUM]['CXIScore'];
            $CXINEEDS = "<br>$CXINEEDS";
            $BoardTotals[$EMPNUM]['CXIScore'] = "<font color='red'>" . $BoardTotals[$EMPNUM]['CXIScore'] . "</font>";
            $Msg[$EMPNUM] .= "<br>Your CXi needs work with a current score of " . $BoardTotals[$EMPNUM]['CXIScore'] . ".";
        }

        if ($Type == 'W') {
            if (!empty($Advisor['C']['RO'])) {
                $ADVISORLPC = $Advisor['C']['LABORSALE'] / $Advisor['C']['RO'];
            } else {
                $ADVISORLPC = 0; // Default value if division is not possible
            }

            $StoreTotalWTTRACK = (int)$StoreTotalWTTRACK + (int)$WTTrack;

            $WTTrack = money_format('%.2n', $WTTrack);
            $BoardTotals[$EMPNUM][$Type]['WTTRACK'] = $WTTrack;
            $BoardTotals[$EMPNUM][$Type]['WTSALES'] = $TOTSALES;
            $StoreTotalWTSALES = $StoreTotalWTSALES + $TOTSALES;
        } elseif ($Type == 'C') {
            $BoardTotals[$EMPNUM][$Type]['TOTALCPSALES'] = $TOTSALES - ($BoardTotals['SUBLET'] ?? 0);
            $ADVISORSALES[$EMPNUM] = $TOTSALES;
            $BoardTotals[$EMPNUM]['DOLLARSPERRO'] = $DOLLARSPERRO;

            if ($TotalWorkingDaysUsed > 0) {
                $CPTrack = ($TOTSALES / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $CPTrack = 0;
            }
            $CPTrack = money_format('%.2n', $CPTrack);

            $CPSALESTRACK[$Name] = $CPTrack;
            $BoardTotals[$EMPNUM][$Type]['CPTRACK'] = $CPTrack;

            if ($TotalWorkingDaysUsed > 0) {
                $LaborTrack = ($LABORSALE / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $LaborTrack = 0;
            }
            $LaborTrack = money_format('%.2n', $LaborTrack);
            $BoardTotals[$EMPNUM][$Type]['LABORTRACK'] = $LaborTrack;

            if ($TotalWorkingDaysUsed > 0) {
                $ROTrack = ($RO / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $ROTrack = 0;
            }
            $ROTrack = round($ROTrack, 0);
            $ROTRACKFORCOMM = $ROTrack;

            if ($ROTrack < $ROTRACKMIN) {
                $ROTrack = "<font color='red'>" . $ROTrack . "</font>";
            } else {
                $ROTrack = "<font color='green'>" . $ROTrack . "</font>";
            }

            $BoardTotals[$EMPNUM][$Type]['ROTRACK'] = $ROTrack;
            $StoreTotalCP += $TOTSALES;
        }

        // Use lowercase if to avoid potential ambiguity (but PHP is case-insensitive)
        if ($CurrentScore !== '') {
            if ($CurrentScore < 4.5) {
                $CurrentScore = "<font color='red'>" . $CurrentScore . "</font>";
            } else {
                $CurrentScore = "<font color='green'>" . $CurrentScore . "</font>";
            }

            $BoardTotals[$EMPNUM]['CSI'] = $CurrentScore;
            $BoardTotals[$EMPNUM]['NEEDED'] = $Needed;

            if ($TotalWorkingDaysUsed > 0) {
                $CSITrack = ($CurrentCount / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $CSITrack = 0;
            }
            $CSITrack = round($CSITrack, 0);
            $BoardTotals[$EMPNUM]['CSITRACK'] = $CSITrack;
        } else {
            $BoardTotals[$EMPNUM]['CSITRACK'] = '';
            $BoardTotals[$EMPNUM]['CSI'] = '';
        }

        // NOTE: This assignment used to use single = which assigns; keep behavior but be explicit:
        if (($Type == 'C' || $Type == 'W' || $Type == 'I') && $EMPNUM !== $LASTADVISOR) {
            $LASTADVISOR = $EMPNUM;

            // Get total RO count 
            $RO = ($BoardTotals[$EMPNUM]['C']['RO'] ?? 0);
            $TOTALCPROS = $TOTALCPROS + ($BoardTotals[$EMPNUM]['C']['RO'] ?? 0);

            preg_match_all("/(4WA) [\d]+ [\d]+ [\w]+ $EMPNUM [\w]+ ([\w]+)/", $_POST['ALIGNTIRES'] ?? '', $Alignments);
            $AlignCount = count($Alignments[0] ?? []);
            $AlignTrack =  $AlignCount;
            $StoreAlignTotal = $StoreAlignTotal + $AlignCount;
            if ($RO > 0) {
                $AlignPerc = $AlignCount / $RO;
            } else {
                $AlignPerc = 0;
            }
            $AlignPerc = round((float)$AlignPerc * 100);

            if ($AlignCount < $AlignMin) {
                $AlignPerc = "<font color='red'>" . $AlignPerc . "%</font>";
            } else {
                $AlignPerc = "<font color='green'>" . $AlignPerc . "%</font>";
            }

            $Aligntotal = $AlignMin - $AlignCount;
            if ($Aligntotal <= 0) {
                $Aligntotal = '0 left';
            } else {
                $Aligntotal = $Aligntotal . " left";
            }
            $BoardTotals[$EMPNUM]['ALIGN'] = $Aligntotal;
            $BoardTotals[$EMPNUM]['ALIGNPERC'] = $AlignPerc;
            $BoardTotals[$EMPNUM]['ALIGNTRACK'] = $AlignTrack;
            $AlignCount = 0;

            if ($DEBUG == 1) {
                print "step 11 complete.";
            }

            preg_match_all("/MB1 .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $TIRES1);
            $Tires = $Tires + count($TIRES1[0] ?? []);
            preg_match_all("/MB2 .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $TIRES2);
            $Tires = $Tires + (2 * count($TIRES2[0] ?? []));
            preg_match_all("/MB3 .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $TIRES3);
            $Tires = $Tires + (3 * count($TIRES3[0] ?? []));
            preg_match_all("/B3G1 .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $B1G1);
            $Tires = $Tires + (1 * count($B1G1[0] ?? []));
            preg_match_all("/MB4 .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $TIRES4);
            $Tires = $Tires + (4 * count($TIRES4[0] ?? []));
            preg_match_all("/FR .*$EMPNUM /", $_POST['ALIGNTIRES'] ?? '', $TIRES5);
            $Tires = $Tires + (1 * count($TIRES5[0] ?? []));

            $StoreTotalTires = $StoreTotalTires + $Tires;

            //show them how many away they are
            $Tirestotal = $TiresMin - $Tires;
            if ($Tirestotal <= 0) {
                $Tirestotal = "<font color='green'>0 left</font>";
            } else {
                $Tirestotal = "<font color='red'>" . $Tirestotal . " left</font>";
            }
            $BoardTotals[$EMPNUM]['TIRES'] = $Tirestotal;

            if ($RO > 0) {
                $TiresPerc = $Tires / $RO;
            } else {
                $TiresPerc = 0;
            }
            $TiresPerc = round((float)$TiresPerc * 100);
            if ($TiresPerc < $TiresMinPer) {
                $TiresPerc = "<font color='red'>" . $TiresPerc . "%</font>";
            } else {
                $TiresPerc = "<font color='green'>" . $TiresPerc . "%</font>";
            }
            $BoardTotals[$EMPNUM]['TIREPERC'] = $TiresPerc;
            if ($DEBUG == 1) {
                print "step 12 complete.";
            }

            $Tires = 0;
            $TIRES1 = 0;
            $TIRES2 = 0;
            $TIRES3 = 0;
            $TIRES4 = 0;
            $TiresPerc = 0;

            ///PROCESS WARRANTY NUMBERS SEPERATELY
            $some_key = isset($_POST['WTNUM']) ? $_POST['WTNUM'] : '';
            $NumWTlines = explode(",", $some_key);

            foreach ($NumWTlines as $NumWTline) {
                if (strpos($NumWTline, $Name) !== false) {
                    $sublet = preg_split('/ /', $NumWTline);
                    $BoardTotals[$EMPNUM]['WARRANTYSUBLET'] = $sublet[9] ?? 0;
                }
            }

            $AdvisorSales = explode("\n", $_POST['NUM'] ?? '');

            foreach ($AdvisorSales as $SalesLine) {
                if (strpos($SalesLine, $Name) !== false) {
                    $AdvisorSalesLine  = preg_split('/\s+/', $SalesLine);
                    $Sales = $AdvisorSalesLine[15] ?? 0;  //is that a thing?
                    $DiscountsP = getAmount($AdvisorSalesLine[7] ?? 0);
                    $DiscountsL = getAmount($AdvisorSalesLine[8] ?? 0);

                    $BoardTotals[$EMPNUM]['C']['LABORSALE'] = ($BoardTotals[$EMPNUM]['C']['LABORSALE'] ?? 0) - $DiscountsL;

                    if (($BoardTotals[$EMPNUM]['C']['HRSSOLD'] ?? 0) > 0) {
                        $BoardTotals[$EMPNUM]['C']['ELR'] = ($BoardTotals[$EMPNUM]['C']['LABORSALE'] ?? 0) / ($BoardTotals[$EMPNUM]['C']['HRSSOLD'] ?? 1);
                        $BoardTotals[$EMPNUM]['C']['ELRB'] = ($BoardTotals[$EMPNUM]['C']['LABORSALE'] ?? 0) / ($BoardTotals[$EMPNUM]['C']['HRSSOLD'] ?? 1);
                    } else {
                        $BoardTotals[$EMPNUM]['C']['ELR'] = 0;
                        $BoardTotals[$EMPNUM]['C']['ELRB'] = 0;
                    }

                    $BoardTotals[$EMPNUM]['C']['ELR'] = money_format('%.2n', $BoardTotals[$EMPNUM]['C']['ELR']);
                    $ELR = $BoardTotals[$EMPNUM]['C']['ELR'];

                    $Discounts = $DiscountsL + $DiscountsP;

                    if ($ELR < $ELRMIN) {
                        $ELR = "<font color='red'>" . $ELR . "</font>";
                    } else {
                        $ELR = "<font color='green'>" . $ELR . "</font>";
                    }
                    if ($DEBUG == 1) {
                        print "step 14 complete.";
                    }

                    $Sales = getAmount($Sales);
                    $Discounts = $Discounts / max($Sales, 1);
                    $Discounts = round((float)$Discounts * 100) . "%";
                    $BoardTotals[$EMPNUM]['DISCOUNTS'] = $Discounts;
                }
            }

            $Numlines = explode("\n", $_POST['NUM'] ?? '');

            foreach ($Numlines as $Numline) {
                $sublet = preg_split('/\s+/', $Numline);
                $BoardTotals[$EMPNUM]['SUBLET'] = $sublet[10] ?? 0;

                if (strpos($Numline, $Name) !== false) {
                    preg_match('/[a-zA-Z]+,([a-zA-Z]+)/', $Numline, $name);
                    $Names[$EMPNUM] = $name[1] ?? '';

                    preg_match_all('/\d+\,?\d+?\.\d+/', $Numline, $match);
                    $BoardTotals[$EMPNUM]['TOTALSALES'] = $match[0][8] ?? 0;
                    $BoardTotals[$EMPNUM]['TOTALSALESSORT'] = $BoardTotals[$EMPNUM]['TOTALSALES'];
                    $BoardTotals[$EMPNUM]['TOTALSALESSORT'] = str_replace(",", "", (string)$BoardTotals[$EMPNUM]['TOTALSALESSORT']);
                    $BoardTotals[$EMPNUM]['TOTALSALESSORT'] = floatval($BoardTotals[$EMPNUM]['TOTALSALESSORT']);

                    if ($TotalWorkingDaysUsed > 0) {
                        $salesPerDay = getAmount($BoardTotals[$EMPNUM]['TOTALSALES']) / $TotalWorkingDaysUsed;
                        $BoardTotals[$EMPNUM]['SALESTRACK'] = $salesPerDay * $TotalWorkingDays;
                    } else {
                        $BoardTotals[$EMPNUM]['SALESTRACK'] = 0;
                    }

                    $BoardTotals[$EMPNUM]['SALESTRACK'] = money_format('%.2n', $BoardTotals[$EMPNUM]['SALESTRACK']);
                }
            }

            $Zaklines = explode("\n", $ZAKPOST ?? '');

            foreach ($Zaklines as $ZakLine) {
                if (strpos($ZakLine, $Name) !== false && strpos($ZakLine, $Name) == 0) {
                    if ($Name == $LastName) {
                        continue;
                    } else {
                        $LastName = $Name;
                    }

                    //have we seen this name already?
                    preg_match_all('/(.*) JOE/', $ZakLine, $NAMEDATA);
                    $SAVENAME = $NAMEDATA[0] ?? [];
                    $ZAKPOST = str_replace($SAVENAME[0] ?? '', '', $ZAKPOST);
                    $ZAKNAMES[] = $SAVENAME[0] ?? '';

                    preg_match_all('/[0-9]+.?/', $ZakLine, $ZAKS);
                    if ($RO > 0) {
                        $ZakPen = ($ZAKS[0][9] ?? 0) / $RO;
                    } else {
                        $ZakPen = 0;
                    }

                    $ZakTotal = $ZAKS[0][9] ?? 0;
                    $ZakTotal = rtrim($ZakTotal);
                    $ZakPen = round((float)$ZakPen * 100);
                    if ($ZakPen < $ZAKMIN) {
                        $ZakPen = "<font color='red'>" . $ZakPen . "%" . "</font>";
                    } else {
                        $ZakPen = "<font color='green'>" . $ZakPen . "%" . "</font>";
                    }
                    $BoardTotals[$EMPNUM]['ZAK'] = $ZakPen;
                    $BoardTotals[$EMPNUM]['ZAKTOTAL'] = $ZakTotal;
                }
            }

            if (getAmount($BoardTotals[$EMPNUM]['SALESTRACK']) < getAmount($ADVISOR[$EMPNUM]['TOTALFORECAST'] ?? 0)) {
                $BoardTotals[$EMPNUM]['SALESTRACK'] = "<font color='red'>" . $BoardTotals[$EMPNUM]['SALESTRACK'] . "</font>";
            } else {
                $BoardTotals[$EMPNUM]['SALESTRACK'] = "<font color='green'>" . $BoardTotals[$EMPNUM]['SALESTRACK'] . "</font>";
            }

            if (getAmount($LaborTrack) < getAmount('40000')) {
                $BoardTotals[$EMPNUM]['LABORTRACK'] = "<font color='red'>" . $LaborTrack . "</font>";
            } else {
                $BoardTotals[$EMPNUM]['LABORTRACK'] = "<font color='green'>" . $LaborTrack . "</font>";
            }

            $StoreTotalSales = $StoreTotalSales  + getAmount($BoardTotals[$EMPNUM]['TOTALSALES']);
            $StoreTotalSalesTrack = $StoreTotalSalesTrack + getAmount($BoardTotals[$EMPNUM]['SALESTRACK']);
            $StoreTotalCP = $StoreTotalCP + getAmount($LABORSALE);
            $StoreTotalCPTrack = $StoreTotalCPTrack + getAmount($LaborTrack);
            $StoreHRSRO = $StoreHRSRO + $NUMHRSRO;
            $StoreROCount = $StoreROCount + $RO;
            $StoreELR = $StoreELR + getAmount($ELR);
            $StoreAlignTotal = $StoreAlignTotal + $AlignCount;
            $StoreAlignTotalTrack = $StoreAlignTotalTrack + $AlignTrack;
            $StoreZakPen = $StoreZakPen + $ZakTotal;
            $StoreDiscounts = $StoreDiscounts + (float)$Discounts;
            $StoreTotalCPForecast = $StoreTotalCPForecast + ($ADVISOR[$EMPNUM]['CPFORECAST'] ?? 0);
            $StoreTotalForecast = $StoreTotalForecast + ($ADVISOR[$EMPNUM]['TOTALFORECAST'] ?? 0);

            if ($DEBUG == 1) {
                print "step 15 complete.";
            }

            //calculate store CSI
            $STORECSI = isset($_POST['STORECSI']) ? $_POST['STORECSI'] : 0;
            $StoreCount = isset($_POST['STORECOUNT']) ? $_POST['STORECOUNT'] : 0;
            $ScoreGoal = isset($_POST['GST']) ? $_POST['GST'] : 0;

            $STORECSINEEDED = (($ScoreGoal * $StoreCount) - ($StoreCount * $STORECSI)) / (100 - $ScoreGoal);
            $LaborTrack = '';
            $CountAdvisor++;

            $Tires = 0;
            $Name = '';
            $HRSRO  = '';
            $Sales  = '';
            $SalesTrack = '';
            $LABORSALE  = '';
            $RO = '';
            $ROTrack = '';
            $ELR = '';
            $AlignCount = '';
            $ZakPen = '';
            $CurrentScore = '';
            $Needed = '';
            $Discounts  = '';
        }
    } // foreach lines

    $ranking = array();
    $BoardTotals = $BoardTotals ?? [];

    foreach ($BoardTotals as $key => $row) {
        // Include advisors if they have C, W, or I entries
        $hasValidData = false;
        $cpSales = 0;
        $wtSales = 0;
        
        if (isset($row['C']) && is_array($row['C']) && isset($row['C']['TOTALCPSALES']) && is_numeric($row['C']['TOTALCPSALES'])) {
            $cpSales = $row['C']['TOTALCPSALES'];
            $hasValidData = true;
        }
        
        if (isset($row['W']) && is_array($row['W']) && isset($row['W']['WTSALES'])) {
            $wtSales = $row['W']['WTSALES'];
            $hasValidData = true;
        }
        
        if (isset($row['I']) && is_array($row['I'])) {
            $hasValidData = true;
        }
        
        if ($hasValidData) {
            $RANKINGS[$key] = $cpSales + $wtSales;

            if ($TotalWorkingDaysUsed > 0) {
                $BoardTotals[$key]['CPSALESTRACK'] = ($cpSales / $TotalWorkingDaysUsed) * $TotalWorkingDays;
                $BoardTotals[$key]['WTSALESTRACK'] = ($wtSales / $TotalWorkingDaysUsed) * $TotalWorkingDays;
            } else {
                $BoardTotals[$key]['CPSALESTRACK'] = 0;
                $BoardTotals[$key]['WTSALESTRACK'] = 0;
            }

            $BoardTotals[$key]['CPSALESTRACK'] = number_format($BoardTotals[$key]['CPSALESTRACK'], 2);
            $BoardTotals[$key]['WTSALESTRACK'] = number_format($BoardTotals[$key]['WTSALESTRACK'], 2);
        }
    }


    if (!empty($RANKINGS)) {
        arsort($RANKINGS);
    }

    $RANKINGS = $RANKINGS ?? [];
    foreach ($RANKINGS as $key => $row) {
        $Advisor = $BoardTotals[$key] ?? [];
        $StoreCPROCount = $StoreCPROCount + ($Advisor['C']['RO'] ?? 0);

        $AdvName = $Advisor['Name'] ?? '';
        $ADVCXISCORE = $Advisor['CXIScore'] ?? '';

        $StoreTotalCP = $StoreTotalCP; // keep use

        if ($DEBUG == 1) {
            print "step 16 complete.";
        }
        if ($_POST['NOCOLOR'] !== '1') {
            print "<!---color-->";

            $AdvEmpNum = $ADVISOR['EMPNUMNAME'] ?? '';

            $sql = "SELECT * FROM `Scott_Advisors` WHERE `Name` = '" . $AdvName . "'";
            $conn = new mysqli($servername, $username, $password, $dbname);
            $result = $conn->query($sql);

            $Fontcolor = '';
            $oldRank = 0;
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $Fontcolor = $row['FONTCOLOR'] ?? '';
                    $oldRank = $row['RANK'] ?? 0;
                }
            }

            $RankMarker = 'style="background-color:' . $Fontcolor . ';"';
            $Fontcolor = '';
            // RANK variable may be undefined; default to 0
            $RANK = $RANK ?? 0;
            if ($oldRank < $RANK) {
                $RankMarker = 'style="background-color:Tomato;"';
                $Fontcolor = 'Tomato';
            } elseif ($oldRank == $RANK) {
                $RankMarker = 'style="background-color:DodgerBlue;"';
                $Fontcolor = 'DodgerBlue';
            } else {
                $RankMarker = 'style="background-color:MediumSeaGreen;"';
                $Fontcolor = 'MediumSeaGreen';
            }
        } else {
            $AdvEmpNum = $ADVISOR['EMPNUMNAME'] ?? '';
            $sql = "SELECT * FROM `Scott_Advisors` WHERE `Name` = '" . $AdvName . "'";
            $conn = new mysqli($servername, $username, $password, $dbname);
            $result = $conn->query($sql);
            $Fontcolor = '';
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $Fontcolor = $row['FONTCOLOR'] ?? '';
                    $RankMarker = 'style="background-color:' . $Fontcolor . ';"';
                }
            }
        }

        if (($Advisor['Name'] ?? '') == '') {
            continue;
        }

        $AdvEmpNum = $ADVISOR['EMPNUMNAME'] ?? '';
        $Name = $Advisor['Name'] ?? '';

        $TotalSales = ($Advisor['C']['TOTALCPSALES'] ?? 0) + ($Advisor['W']['WTSALES'] ?? 0);
        $OldCommission = .065 * $TotalSales;
        $NewCommission = .03 * ($Advisor['W']['WTSALES'] ?? 0);

        $Multiplier = 4;

        // fix names for MPI mapping (original logic was odd; keep minimal transformation)
        $NameLc = strtolower($Advisor['Name'] ?? '');
        $NameLc = ucfirst($NameLc);

        if (($MPI[$NameLc]['Given'] ?? 0) < 90) {
            $MPI[$NameLc]['Given'] = "<font color='red'>" . ($MPI[$NameLc]['Given'] ?? '0') . "%</font>";
        } else {
            $MPI[$NameLc]['Given'] = "<font color='green'>" . ($MPI[$NameLc]['Given'] ?? '0') . "%</font>";
            $MPI1 = true;
        }

        if (($MPI[$NameLc]['Usage'] ?? 0) < 90) {
            $MPI[$NameLc]['Usage'] = "<font color='red'>" . ($MPI[$NameLc]['Usage'] ?? '0') . "%</font>";
        } else {
            $MPI[$NameLc]['Usage'] = "<font color='green'>" . ($MPI[$NameLc]['Usage'] ?? '0') . "%</font>";
            $MPI2 = true;
        }

        if (!empty($MPI1) && !empty($MPI2)) {
            $Multiplier = $Multiplier + 1;
        }

        if (strpos($ADVCXISCORE, 'green') !== false) {
            $Multiplier = $Multiplier + .5;
            $multi = ($multi ?? '') . 'cxi ';
        } else {
            $Multiplier = $Multiplier - .5;
            $multi = ($multi ?? '') . '-cxi ';
        }

        if (
            strpos($Advisor['BATTPERC'] ?? '', 'green') !== false &&
            strpos($Advisor['WIPERPERC'] ?? '', 'green') !== false &&
            strpos($Advisor['CABINPERC'] ?? '', 'green') !== false &&
            strpos($Advisor['AIRFILTERPERC'] ?? '', 'green') !== false &&
            strpos($Advisor['BRAKEPERC'] ?? '', 'green') !== false &&
            strpos($Advisor['TIREPERC'] ?? '', 'green') !== false
        ) {
            $Multiplier = $Multiplier + 1;
            $multi = ($multi ?? '') . 'comm ';
        }

        if (strpos((string)($Advisor['ZAK'] ?? ''), 'green') !== false) {
            $Multiplier = $Multiplier + 1;
            $multi = ($multi ?? '') . 'zak ';
        }

        if (strpos($Advisor['TIRES'] ?? '', 'green') !== false) {
            $Multiplier = $Multiplier + .5;
            $multi = ($multi ?? '') . 'tires ';
        }

        if (strpos($Advisor['ALIGNPERC'] ?? '', 'green') !== false) {
            $Multiplier = $Multiplier + 1;
            $multi = ($multi ?? '') . 'align ';
        }

        $ELRB = $Advisor['C']['ELRB'] ?? 0;
        if ($ELRB > 110) {
            if (strpos($Advisor['C']['HRSRO'] ?? '', 'green') !== false) {
                $Multiplier = $Multiplier + 1;
                $multi = ($multi ?? '') . 'HRS/RO & ELR ';
            }
        }

        if (($Advisor['C']['LABORSALE'] ?? 0) > 30000) {
            $Multiplier = $Multiplier + 1;
        }

        $premulti = $Multiplier;
        if ($Multiplier != 0) {
            $Multiplier = $Multiplier / 100;
        } else {
            $Multiplier = 0;
        }

        $NewCommission = $NewCommission + ($Multiplier * ($Advisor['C']['TOTALCPSALES'] ?? 0));
        $Possible_Commission = .1 * ($Advisor['C']['TOTALCPSALES'] ?? 0);
        $Possible_Commission = $Possible_Commission + (.03 * ($Advisor['W']['WTSALES'] ?? 0));

        $ADVISORLPC = 0;
        if (($Advisor['C']['RO'] ?? 0) != 0) {
            $ADVISORLPC = ($Advisor['C']['LABORSALE'] ?? 0) / ($Advisor['C']['RO'] ?? 1);
        }
        $ADVISORLPC = money_format('%.2n', $ADVISORLPC);

        $Advisor['Name'] = str_replace("_", " ", $Advisor['Name'] ?? '');
        $Newhoursperroarr[] = $Advisor['C']['HRSRO'] ?? '';
        $TABLE .= " <tr>
<td $RankMarker>" . ($Names[$EmpNum] ?? '') . " " . ($Advisor['Name'] ?? '') . "<br>" . number_format($NewCommission ?? 0, 2, '.', ',') . "</td>
<td>" . number_format($Possible_Commission ?? 0, 2, '.', ',') . "</td>
<td>" . ($ADVISORLPC ?? '') . "</td>
<td>" . ($Advisor['C']['HRSRO'] ?? '') . "</td>
<td>$" . ($Advisor['C']['DOLLARSPERRO'] ?? '') . "</td>
<td>" . number_format($Advisor['C']['TOTALCPSALES'] ?? 0, 2, '.', ',') . "</td>
<td>" . ($Advisor['CPSALESTRACK'] ?? '') . "</td>
<td>" . number_format($Advisor['C']['LABORSALE'] ?? 0, 2, '.', ',') . "</td>
<td>" . ($Advisor['LABORTRACK'] ?? '') . "</td>
<td>" . number_format($Advisor['W']['WTSALES'] ?? 0, 2, '.', ',') . "</td>
<td>" . ($Advisor['WTSALESTRACK'] ?? '') . "</td>
<td>" . ($Advisor['C']['RO'] ?? '') . "</td>
<td>" . ($Advisor['C']['ROTRACK'] ?? '') . "</td>
<td>" . ($Advisor['C']['ELR'] ?? '') . "</td>
<td>" . ($Advisor['ALIGNPERC'] ?? '') . "<br>(" . ($Advisor['ALIGN'] ?? '') . ") " . ($Advisor['ALIGNTRACK'] ?? '') . "</td>
<td>" . ($Advisor['ZAK'] ?? '') . " (" . ($Advisor['ZAKTOTAL'] ?? '') . ")</td>
<td>" . ($ADVCXISCORE ?? '') . "</td>
<td>" . ($Advisor['DISCOUNTS'] ?? '') . "</td>
<td>" . ($Advisor['TIREPERC'] ?? '') . "<br>(" . ($Advisor['TIRES'] ?? '') . ")</td>
</tr>";

        $multi = '';

        if ($DEBUG == 1) {
            print "step 19 complete.";
        }
        if ($_POST['PAYSHEET'] == '1') {
            $TotalSales = ($Advisor['C']['TOTALCPSALES'] ?? 0) + ($Advisor['W']['WTSALES'] ?? 0);
            $OldCommission = .065 * $TotalSales;
            $NewCommission = .03 * ($Advisor['W']['WTSALES'] ?? 0);
            $Multiplier = 4;

            if (strpos($ADVCXISCORE ?? '', 'green') !== false) {
                $Multiplier = $Multiplier + .5;
            }
            if (strpos($Advisor['MPI'] ?? '', 'green') !== false) {
                $Multiplier = $Multiplier + 1;
            }
            if (strpos($Advisor['ZAK'] ?? '', 'green') !== false) {
                $Multiplier = $Multiplier + 1;
            }
            if (($Advisor['TIRES'] ?? 0) >= 40) {
                $Multiplier = $Multiplier + .5;
            }
            if (strpos($Advisor['ALIGN'] ?? '', 'green') !== false) {
                $Multiplier = $Multiplier + 1;
            }

            $NewCommission = $NewCommission + ($Multiplier * ($Advisor['C']['TOTALCPSALES'] ?? 0));
            $fixedname = $Advisor['Name'] ?? '';
            if (strpos($fixedname, 'OTERO-GON') !== false) {
                $fixedname = "OTERO-GONALEZ";
            }
            $PAYTable .= "<tr><td>" . $fixedname . "</td><td>" . money_format('%.2n', $TotalSales) . "</td><td>" . money_format('%.2n', $Advisor['C']['TOTALCPSALES'] ?? 0) . "</td><td>" . money_format('%.2n', $Advisor['W']['WTSALES'] ?? 0) . "</td><td>" . money_format('%.2n', $OldCommission) . "</td><td>" . money_format('%.2n', $NewCommission) . "</td></tr>";

            $TotalCommission += $NewCommission;
            $OldCommission = 0;
            $NewCommission = 0;
            $TotalSales = 0;
        }

        if (!is_array($EMAIL)) {
            $EMAIL = [];
        }
        $EMAIL[$EmpNum] = "";

        $Name = $Advisor['Name'] ?? '';
        $EMPNUM = $GLOBALS[$Name]['EMPNUM'] ?? '';

        if ($_POST['NOCOLOR'] !== '1') {
            $sql = "INSERT INTO Scott_Advisors (ID, RANK, FONTCOLOR, Name) VALUES ('$EMPNUM', '$RANK', '$Fontcolor', '$Name') ON DUPLICATE KEY UPDATE RANK='$RANK', FONTCOLOR='$Fontcolor'";
            $conn = new mysqli($servername, $username, $password, $dbname);
            $result = $conn->query($sql);
            $CSIHTML = '';
            $RANK++;
        }
    } // end foreach RANKINGS

    if ($DEBUG == 1) {
        print "step 20 complete.";
    }

    function contains($haystack, $needle) {
        return $needle !== '' && strpos($haystack, $needle) !== false;
    }

    
    

    function calculateThanksgivingDate($year) {
        $date = new DateTime("{$year}-11-01");
        $dayOfWeek = $date->format('N');
        $offset = 4 - $dayOfWeek; // Calculate the offset to the fourth Thursday (4 - current day of the week)
        if ($offset < 0) {
            $offset += 7; // Ensure it's a positive number
        }
        $date->modify("+{$offset} weeks");

        return $date->format('Y-m-d');
    }

   
   

    ///print_r($BoardTotals);

    $rap = $_POST['RAP'] ?? ''; // Defaults to an empty string if 'RAP' is not set

    if (!$rap) {
        $servername = "localhost";
        $username   = "jlyne_shuttle";
        $password   = "s1stanley";
        $dbname     = "jlyne_Advisor_Commander";

        $sql = "SELECT * FROM `Scott_Emails`";
        $conn = new mysqli($servername, $username, $password, $dbname);
        $result = $conn->query($sql);

        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $EMAIL_LIST = $row['EMAILS'];
            }
        }

        $sql = "SELECT * FROM `Scott_NAMES`";
        $conn = new mysqli($servername, $username, $password, $dbname);
        $result = $conn->query($sql);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $NAME_LIST = $row['NAMES'];
            }
        }

        $sql = "SELECT * FROM `Scott_Board`";
        $conn = new mysqli($servername, $username, $password, $dbname);
        $result = $conn->query($sql);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $RO_TRACK = $row['RO_TRACK'];
                $CXI = $row['CXI'];
                $HRSRO = $row['HRSRO'];
                $ALIGN = $row['ALIGN'];
                $ELR = $row['ELR'];
                $ZAK_MIN = $row['ZAK'];
                $TIRES = $row['TIRES'];

                // Convert DB holiday CSV into array
                $raw = strtolower(trim($row['HOLIDAYS'] ?? ''));
                $HOLIDAY_LIST = array_filter(array_map('trim', explode(',', $raw)));
                if (!is_array($HOLIDAY_LIST)) {
                    $HOLIDAY_LIST = [];
                }
            }
        }
?>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

 <style>
    /* Style for the tooltip container */
    .tooltip {
      position: relative;
      display: inline-block;
    }

    /* Style for the tooltip text */
    .tooltip .tooltiptext {
      visibility: hidden;
      width: 120px;
      background-color: #333;
      color: #fff;
      text-align: center;
      border-radius: 6px;
      padding: 5px;
      position: absolute;
      z-index: 1;
      bottom: 125%; /* Position the tooltip above the text */
      left: 50%;
      margin-left: -60px; /* Center the tooltip above the text */
      opacity: 0;
      transition: opacity 0.3s;
    }

    /* Show the tooltip when hovering over the container */
    .tooltip:hover .tooltiptext {
      visibility: visible;
      opacity: 1;
    }
  </style>

</head>
<body>
<div class="top-right-logo">
    <img src="https://menucommander.com/MenuCommanderLogoWB.png" alt="Menu Commander Logo">
</div>


<style>
/* === Top-Right Logo Styling === */
.top-right-logo {
    position: fixed;
    top: 12px;
    right: 12px;
    z-index: 9999;
}

.top-right-logo img {
    width: 160px;             /* adjust size as needed */
    height: auto;
    filter: drop-shadow(0 0 6px rgba(0,0,0,0.7));
    transition: transform 0.2s ease;
}

.top-right-logo img:hover {
    transform: scale(1.05);
}
/* ==== Toyota GR Style (Carbon Fiber) ==== */

/* Carbon fiber background */
body {
    background: #111 url('data:image/svg+xml,\
    <svg xmlns="http://www.w3.org/2000/svg" width="60" height="60" viewBox="0 0 60 60">\
    <rect width="60" height="60" fill="%23111111"/>\
    <path d="M0 0 L60 60 M-30 0 L60 90 M0 -30 L90 60" stroke="%23161616" stroke-width="8" />\
    </svg>') repeat;
    background-size: 120px 120px;
    font-family: "Roboto", sans-serif;
    color: #f5f5f5;
}

/* Form container */
.form-wrapper {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}

/* Section card */
.gr-card {
    background: #1a1a1a;
    border: 1px solid #333;
    border-left: 4px solid #d50000; /* GR red stripe */
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 30px;
    box-shadow: 0 0 18px rgba(0,0,0,0.6);
}

/* Section title */
.gr-card h2 {
    margin-top: 0;
    color: #fff;
    font-size: 22px;
    border-bottom: 2px solid #d50000;
    padding-bottom: 6px;
    margin-bottom: 16px;
    font-weight: 700;
    letter-spacing: 1px;
}

/* Inputs */
.gr-input,
textarea,
input[type="file"] {
    width: 100%;
    background: #111;
    border: 1px solid #444;
    border-radius: 6px;
    padding: 10px;
    color: #eee;
    margin-top: 6px;
    margin-bottom: 16px;
    font-size: 15px;
}

.gr-input:focus,
textarea:focus {
    border-color: #d50000;
    outline: none;
    box-shadow: 0 0 10px rgba(213,0,0,0.3);
}

/* Checkbox labels */
.gr-checkbox-label {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
    font-size: 16px;
}

.gr-checkbox-label input {
    margin-right: 8px;
    transform: scale(1.3);
}

/* Submit Button */
.gr-submit {
    width: 100%;
    padding: 14px;
    background: #d50000;
    border: none;
    border-radius: 8px;
    color: white;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: .5px;
    cursor: pointer;
    transition: 0.3s;
}

.gr-submit:hover {
    background: #ff1a1a;
    box-shadow: 0 0 18px rgba(255, 0, 0, 0.5);
}

/* Tooltip */
.tooltip {
    position: relative;
    display: inline-block;
    cursor: help;
    color: #d50000;
    font-weight: bold;
}

.tooltip .tooltiptext {
    visibility: hidden;
    width: 240px;
    background-color: #000;
    color: #fff;
    text-align: left;
    border-radius: 6px;
    padding: 10px;
    position: absolute;
    z-index: 10;
    bottom: 130%;
    left: 50%;
    margin-left: -120px;
    opacity: 0;
    transition: opacity 0.3s;
    border: 1px solid #d50000;
}

.tooltip:hover .tooltiptext {
    visibility: visible;
    opacity: 1;
}

/* Grid layout for inputs */
.gr-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 20px;
}
</style>


<!-- ============ BEGIN NEW GR FORM ============ -->

<form action="scott_board.php" method="post" enctype="multipart/form-data">
<div class="form-wrapper">

    <!-- MINIMUMS -->
    <div class="gr-card">
        <h2>Performance Minimums</h2>
        <div class="gr-grid">
            <div><label>CXI Minimum</label><input class="gr-input" type="text" name="CXIMIN" value="<?php echo $CXI; ?>"></div>
            <div><label>RO Minimum</label><input class="gr-input" type="text" name="RO_TRACK" value="<?php echo $RO_TRACK; ?>"></div>
            <div><label>ELR Minimum</label><input class="gr-input" type="text" name="ELR" value="<?php echo $ELR; ?>"></div>
            <div><label>Alignment Minimum</label><input class="gr-input" type="text" name="ALIGN" value="<?php echo $ALIGN; ?>"></div>
            <div><label>HRS/RO Minimum</label><input class="gr-input" type="text" name="HRSRO" value="<?php echo $HRSRO; ?>"></div>
            <div><label>ZAK Minimum</label><input class="gr-input" type="text" name="ZAK_MIN" value="<?php echo $ZAK_MIN; ?>"></div>
            <div><label>Tire Minimum</label><input class="gr-input" type="text" name="TIRES" value="<?php echo $TIRES; ?>"></div>
        </div>
    </div>

    <!-- EMAIL LIST -->
    <div class="gr-card">
        <h2>Email Settings</h2>
        <label>Emails (comma separated):</label>
        <textarea name="EMAILS" rows="2"><?php echo $EMAIL_LIST; ?></textarea>
    </div>

    <!-- NAME EXCLUSIONS -->
    <div class="gr-card">
        <h2>Excluded Advisors</h2>
        <label>Names NOT to include on the board (comma separated):</label>
        <textarea name="NAMES" rows="2"><?php echo $NAME_LIST; ?></textarea>
    </div>

    <!-- HOLIDAYS -->
<div class="gr-card">
    <h2>Observed Holidays</h2>
    <p>Select which holidays the system should treat as non-working:</p>

  <?php
$selected = (is_array($HOLIDAY_LIST)) ? $HOLIDAY_LIST : [];

function isChecked($h, $selected) {
    return (is_array($selected) && in_array($h, $selected)) ? "checked" : "";
}
?>

<div class="holiday-checkboxes">

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="new_years" <?= isChecked('new_years', $selected); ?>>
        New Year’s Day (January 1)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="mlk_day" <?= isChecked('mlk_day', $selected); ?>>
        Martin Luther King Jr. Day (3rd Monday in January)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="presidents_day" <?= isChecked('presidents_day', $selected); ?>>
        Presidents Day / Washington’s Birthday (3rd Monday in February)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="memorial_day" <?= isChecked('memorial_day', $selected); ?>>
        Memorial Day (Last Monday in May)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="juneteenth" <?= isChecked('juneteenth', $selected); ?>>
        Juneteenth (June 19)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="fourth_july" <?= isChecked('fourth_july', $selected); ?>>
        Independence Day / Fourth of July (July 4)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="labor_day" <?= isChecked('labor_day', $selected); ?>>
        Labor Day (1st Monday in September)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="columbus_day" <?= isChecked('columbus_day', $selected); ?>>
        Columbus Day / Indigenous Peoples’ Day (2nd Monday in October)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="veterans_day" <?= isChecked('veterans_day', $selected); ?>>
        Veterans Day (November 11)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="thanksgiving" <?= isChecked('thanksgiving', $selected); ?>>
        Thanksgiving (4th Thursday in November)
    </label>

    <label class="gr-checkbox-label">
        <input type="checkbox" name="holidays[]" value="christmas" <?= isChecked('christmas', $selected); ?>>
        Christmas Day (December 25)
    </label>

</div>



    <!-- OPTIONS -->
    <div class="gr-card">
        <h2>Options & Flags</h2>

        <label class="gr-checkbox-label">
            <input type="checkbox" name="EMAIL" value="1"> Send Update Email
        </label>

        <label class="gr-checkbox-label">
            <input type="checkbox" name="NOCOLOR" value="1"> Do Not Update Rank Colors
        </label>

        <div class="tooltip">
            Debug Mode
            <span class="tooltiptext">
                Turn this on ONLY if the board is giving errors.<br>
                Noel receives full debug data.
            </span>
        </div>
        <label class="gr-checkbox-label">
            <input type="checkbox" name="DEBUG" value="DEBUG"> Send Debug Info
        </label>
    </div>

    <!-- GROSS -->
    <div class="gr-card">
        <h2>Gross & Quotes</h2>
        <label>Motivational Quote:</label>
        <textarea name="QUOTE" rows="2"></textarea>

        <label>Current Gross:</label>
        <input class="gr-input" type="text" name="STOREPROJECTEDGROSS">
    </div>

    <!-- RAP -->
    <div class="gr-card">
        <h2>RAP Content</h2>
        <textarea name="RAP" rows="5"></textarea>
    </div>

    <!-- FILE UPLOADS -->
    <div class="gr-card">
        <h2>Upload Files</h2>
        <label>CXI File:</label>
        <input type="file" name="CXI">

        <label>Alignment & Tire Op Code History:</label>
        <textarea name="ALIGNTIRES" rows="4"></textarea>

        <label>ZAK:</label>
        <textarea name="ZAK" rows="4"></textarea>

        <label>Advisor Sales Summary - CP:</label>
        <textarea name="NUM" rows="5"></textarea>
    </div>

    <!-- SUBMIT -->
    <div class="gr-card">
        <button class="gr-submit" type="submit">GENERATE BOARD</button>
    </div>

</div>
</form>

<!-- ============ END NEW GR FORM ============ -->




 </body>

 </html>

<? }else{ 

$HTMLEMAIL ="<center><strong>" . $_POST['QUOTE'] . "</strong></center><br><br><br>";



$HTMLEMAIL .= "<table cellpadding='10' style='width:100%' border='1'>

   <tr><td>Name</td><td>Potential Commission</td><td>LPC</td><td>Hrs/RO</td><td>$/RO</td><td>CP Sales</td><td>CP Track</td><td>CP Labor</td><td>CP Labor Track</td><td>Warr Sales</td><td>Warr Track</td><td>CP Tickets</td><td>Ticket Track</td><td>ELR</td><td>Alignments</td><td>Zak</td><td>CXi</td><td>Disc.</td><td>Tires</td></tr>";





  ?>

<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN">

<html>

<head>

<title>Board Creator</title>

<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1">

<style>

table, th, td {

  border: 1px solid black;

}

</style>

</head>

<!-- CP Labor  CP Labor Track  Warr Sales-->

<body>

<table cellpadding="10" style="width:100%">

   <tr><td>Name</td><td>Potential<br>Commission</td><td>LPC</td><td>Hrs/RO</td><td>$/RO</td><td>CP Sales</td><td>CP Track</td><td>Labor Track</td><td>CP Labor</td><td>Warr Sales</td><td>Warr Track</td><td>CP Tickets</td><td>Ticket Track</td><td>ELR</td><td>Alignments</td><td>Zak</td><td>CXi</td><td>Discounts</td><td>Tires</td></tr>

<?php 

$AdvisorCount = $CountAdvisor;







if ($AdvisorCount > 0) {
    $StoreDiscounts = number_format($StoreDiscounts / $AdvisorCount, 0) . "%";
} else {
    $StoreDiscounts = "N/A"; // Handle the case where division is not possible
}

if ($AdvisorCount > 0) {
    $StoreHRSROTOTAL = number_format($StoreHRSRO / $AdvisorCount, 2);
    $StoreELR = number_format($StoreELR / $AdvisorCount, 2);
} else {
    $StoreHRSROTOTAL = "N/A";
    $StoreELR = "N/A";
}

if ($TotalWorkingDaysUsed > 0) {
    $StoreROCountTrack = ($TOTALCPROS / $TotalWorkingDaysUsed) * $TotalWorkingDays;
    $StoreAlignTotalTrack = ($StoreAlignTotal / $TotalWorkingDaysUsed) * $TotalWorkingDays;
    $StoreTotalTiresTrack = ($StoreTotalTires / $TotalWorkingDaysUsed) * $TotalWorkingDays;
} else {
    $StoreROCountTrack = 0;
    $StoreAlignTotalTrack = 0;
    $StoreTotalTiresTrack = 0;
}

$StoreROCountTrack = number_format($StoreROCountTrack, 0);
$StoreAlignTotalTrack = number_format($StoreAlignTotalTrack, 0);

if ($AdvisorCount > 0) {
    $StoreTotalTiresTrack = number_format($StoreTotalTiresTrack / $AdvisorCount, 0);
} else {
    $StoreTotalTiresTrack = "N/A";
}

if ($StoreCPROCount > 0) {
    $StoreZakPen = $StoreZakPen / $StoreCPROCount;
    $StoreZakPen = round((float)$StoreZakPen * 100);
} else {
    $StoreZakPen = 0;
}

$STORECSINEEDED = number_format($STORECSINEEDED, 0);

if ($STORECSINEEDED < 0) {
    $STORECSINEEDED = 0;
}

/*
$StoreHRSROTOTAL = number_format($StoreHRSRO/$AdvisorCount, 2);

$StoreROCountTrack  = ($TOTALCPROS / $TotalWorkingDaysUsed) * $TotalWorkingDays;

$StoreROCountTrack  = number_format($StoreROCountTrack, 0);

$StoreELR = number_format($StoreELR/$AdvisorCount, 2);



$StoreTotalTiresTrack  = ($StoreTotalTires / $TotalWorkingDaysUsed) * $TotalWorkingDays;

$StoreTotalTiresTrack = number_format($StoreTotalTiresTrack/$AdvisorCount, 0);



$StoreAlignTotalTrack  = ($StoreAlignTotal / $TotalWorkingDaysUsed) * $TotalWorkingDays;

$StoreAlignTotalTrack  = number_format($StoreAlignTotalTrack, 0);



$StoreZakPen  = $StoreZakPen / $StoreCPROCount;



$StoreZakPen = round((float)$StoreZakPen * 100 );

$STORECSINEEDED  = number_format($STORECSINEEDED, 0);

if($STORECSINEEDED < 0){

$STORECSINEEDED = 0;

}

*/

if($StoreZakPen < $ZAKMIN){

$StoreZakPen = "<font color='red'>" . $StoreZakPen . "%" . "</font>";

}else{

$StoreZakPen = "<font color='green'>" . $StoreZakPen . "%" . "</font>";

}

////$DOLLARSPER = money_format('%.2n', ($StoreTotalWTSALES + $StoreTotalSales) / $TOTALCPROS);
if ($TOTALCPROS > 0) {
    $DOLLARSPER = number_format(($StoreTotalWTSALES + $StoreTotalSales) / $TOTALCPROS, 2);
} else {
    $DOLLARSPER = "N/A"; // Handle the case where division is not possible
}



$STOREPROJECTEDGROSS = money_format('%.2n', $STOREPROJECTEDGROSS);

//was $StoreHRSTOTAL
if ($TOTALCPROS > 0) {
    $STORELABORPERCOPY = $TOTALCPLABORSALES / $TOTALCPROS;
} else {
    $STORELABORPERCOPY = 0; // Default value if division is not possible
}

$STORELABORPERCOPY = money_format('%.2n', $STORELABORPERCOPY);

$FINALELR = number_format((float)$FINALELR, 2, '.', '');

if ($TOTALCPROS > 0) {
    $StoreAlignPercentage = $StoreAlignTotal / $TOTALCPROS;
} else {
    $StoreAlignPercentage = 0; // Default value if division is not possible
}

$StoreAlignPercentage = $StoreAlignPercentage * 100;
$StoreAlignPercentage = number_format((float)$StoreAlignPercentage, 0, '.', '') . "%";


//attempt to calculate hrs/ro even though CDK is screwing it up, lol
$Newhoursperroarr = str_replace_json("<font color='green'>", "", $Newhoursperroarr);
$Newhoursperroarr = str_replace_json("<font color='red'>", "", $Newhoursperroarr);
$Newhoursperroarr = str_replace_json("</font>", "", $Newhoursperroarr);

$a = array_filter($Newhoursperroarr, function($x) { return $x !== ''; });
if (count($a) > 0) {
    $STOREHOURSPER = array_sum($a) / count($a);
} else {
    $STOREHOURSPER = 0; // Default value if the array is empty
}
$STOREHOURSPER = number_format((float)$STOREHOURSPER, 2, '.', '');



$TABLE .= " <tr><td>Proj. Gross $STOREPROJECTEDGROSS</td><td></td><td>$STORELABORPERCOPY</td><td>$STOREHOURSPER</td><td>$DOLLARSPER</td><td>" . money_format('%.2n', $StoreTotalSales) . "</td><td>" . money_format('%.2n', $StoreTotalSalesTrack) . "</td><td>" . money_format('%.2n', $TOTALCPLABORSALES) . " CP Labor<br><hr>$STORELABORPERCOPY Per Copy</td><td>" . money_format('%.2n', $TOTALCPLABORSALESTRACK) . "</td><td>" . money_format('%.2n', $StoreTotalWTSALES) . "</td><td>" . money_format('%.2n',$StoreTotalWTTRACK) . "</td><td>$TOTALCPROS</td><td>$StoreROCountTrack</td><td>$FINALELR</td><td>$StoreAlignTotal / $StoreAlignPercentage </td><td>$StoreZakPen</td><td>$STORECXISCORE</td><td>$StoreDiscounts</td><td>$StoreTotalTires</td></tr>";

$EMAILTOPPER = "
<strong>Store Totals:</strong><br><br>
Projected Gross = $STOREPROJECTEDGROSS<Br>
Hrs/RO = $STOREHOURSPER<br>
$/RO = $DOLLARSPER<bR>
CP LPC = $STORELABORPERCOPY<br>
CP ROS = $TOTALCPROS<br>
ELR = $FINALELR<br>
Total Alignments = $StoreAlignTotal<br>
Alignment Penetration = $StoreAlignPercentage<br>
Total Tires = $StoreTotalTires<br>
Total Discount percentage = $StoreDiscounts<br><hr>
";













$HTMLEMAIL .= $TABLE . "</table>";






// Save selected holiday NAMES (CSV)
$selectedHolidays = $_POST['holidays'] ?? [];
$holidayCsv = implode(',', $selectedHolidays);

$sql = "UPDATE `Scott_Board` SET 
        `RO_TRACK` = '{$_POST['RO_TRACK']}',
        `TIRES` = '{$_POST['TIRES']}',
        `CXI` = '{$_POST['CXIMIN']}',
        `HRSRO` = '{$_POST['HRSRO']}',
        `ZAK` = '{$_POST['ZAK_MIN']}',
        `HOLIDAYS` = '{$holidayCsv}',
        `ELR` = '{$_POST['ELR']}',
        `ALIGN` = '{$_POST['ALIGN']}'
        WHERE `ID` = '1'";

$conn       = new mysqli( $servername, $username, $password, $dbname );

$result = $conn->query( $sql ); # Place the result into an array





// === XML EXPORT SECTION ===
// Choose where to save
$xmlFile = __DIR__ . "/scott_board_export.xml";

$xml = new SimpleXMLElement('<DealershipBoard/>');

// Add general info if available
$xml->addChild('Date', date('Y-m-d'));
$xml->addChild('Dealership', 'Joe Myers Toyota');

// Loop through each advisor and output their stats
foreach ($BoardTotals as $advisorId => $stats) {
    // Skip if not a valid advisor row
    if (!is_array($stats)) continue;

    $advisor = $xml->addChild('Advisor');
    $advisor->addAttribute('id', $advisorId);

    foreach ($stats as $key => $value) {
        // Handle nested or invalid keys gracefully
        if (is_array($value)) continue;
        $advisor->addChild($key, htmlspecialchars((string)$value));
    }
}

// Save the XML file
$xml->asXML($xmlFile);
// === XML EXPORT SECTION ===






// Always set content-type when sending HTML email

$headers = "MIME-Version: 1.0" . "\r\n";

$headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";



// More headers

$headers .= 'From: <SMichael@joemyerstoyota.com>' . "\r\n";



$sql = "UPDATE `Scott_NAMES` SET `NAMES` = '" . strtoupper($_POST['NAMES']) . "' WHERE `ID` = '1'";

$conn       = new mysqli( $servername, $username, $password, $dbname );

$result = $conn->query( $sql ); # Place the result into an array



if (isset($_POST['EMAIL']) && $_POST['EMAIL'] == '1') {



$sql = "UPDATE `Scott_Emails` SET `EMAILS` = '" . strtoupper($_POST['EMAILS']) . "' WHERE `ID` = '1'";

$conn       = new mysqli( $servername, $username, $password, $dbname );

$result = $conn->query( $sql ); # Place the result into an array

$HTMLEMAIL = $EMAILTOPPER . $HTMLEMAIL;

/*
BEGIN SENDING EMAIL
// multiple recipients
$to  = $_POST['EMAILS'];

// subject
$subject = 'Daily Service Update';

// message
$message = $HTMLEMAIL;

// To send HTML mail, the Content-type header must be set
$headers  = 'MIME-Version: 1.0' . "\r\n";
$headers .= 'Content-type: text/html; charset=iso-8859-1' . "\r\n";

// Additional headers
$headers .= 'From: Daily Update <noel.hanback@gmail.com>' . "\r\n";
$headers .= 'Cc: noel.hanback@gmail.com' . "\r\n";
*/


//Create an instance; passing `true` enables exceptions
$mail = new PHPMailer(true);

    //Server settings
  
    $mail->isSMTP();                                            //Send using SMTP
    $mail->Host       = 'mail.menucommander.com';                     //Set the SMTP server to send through
    $mail->SMTPAuth   = true;                                   //Enable SMTP authentication
    $mail->Username   = 'email@menucommander.com';                     //SMTP username
    $mail->Password   = 'sendemail1202';                               //SMTP password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;            //Enable implicit TLS encryption
    $mail->Port       = 465;                                    //TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`

    //Recipients
    $mail->setFrom('email@menucommander.com', 'Board Mailer');
    $mail->addAddress('SMichael@joemyerstoyota.com', 'Scott Michael');     //Add a recipient
    $mail->addReplyTo('SMichael@joemyerstoyota.com', 'Scott Michael');

   $mail->addBCC('noel.hanback@gmail.com');

  $addresses = explode(',',$_POST['EMAILS']);
    foreach ($addresses as $address) {
        $mail->addBCC($address);
           }
           
    //Content
    $mail->isHTML(true);                                  //Set email format to HTML
    $mail->Subject = 'Daily Service Update';
    $mail->Body    = $HTMLEMAIL;;
   //$mail->AltBody = 'This is the body in plain text for non-HTML mail clients';

    $mail->send();



}



echo $TABLE; 

//ADD TABLE TO DB



$HEADER_HTML = $HEADER_HTML ?? ''; // Ensure $HEADER_HTML is not null
$HEADER_HTML = base64_encode($HEADER_HTML);

$TABLE = base64_encode($TABLE);



$sql = "UPDATE `SCOTT_HTML` SET `HEADER_HTML` = '$HEADER_HTML', `TABLE_HTML` = '$TABLE', `FONTCOLOR` = '$Fontcolor' WHERE `ID` = '1'";



  $conn       = new mysqli( $servername, $username, $password, $dbname );

      $result = $conn->query( $sql ); # Place the result into an array







}



function compare($a, $b)

{

   return ($a['TOTALSALESSORT']< $b['TOTALSALESSORT']);

}



function array_sort_by_column($arr, $col, $dir = SORT_ASC) {

    $sort_col = array();

    foreach ($arr as $key=> $row) {

        $sort_col[$key] = $row[$col];

    }



    array_multisort($sort_col, $dir, $arr);

}



function round_down($number, $precision = 3)

{

    $fig = (int) str_pad('1', $precision, '0');

    return (floor($number * $fig) / $fig);

}



?>

</table>



</body>

</html>



<?

if (isset($_POST['PAYSHEET']) && $_POST['PAYSHEET'] == '1') {



print "<br><br><br><br><br><table cellpadding='20'>";



print "<tr><td>Advisor Name</td><td>Total Sales Warranty & CP</td><td>Cp Sales</td><td>Warranty Sales</td><td>Old Commission</td><td>New Commission</td></tr>";









print $PAYTable;



print "</table>";

print "Total commission= "  . money_format('%.2n', $TotalCommission);



}


function money_format($nill, $amount) {
    $amount = $amount ?? 0; // Default to 0 if $amount is null
    $amount = (float) $amount; // Ensure $amount is a float
    $formattedAmount = '$' . number_format($amount, 2, '.', ',');
    return $formattedAmount;
}


}
?>