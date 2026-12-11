<?php

namespace App\Http\Controllers\Reports;

use App\Excel\Contribution;
use App\Excel\ContributionSorted;
use App\Http\Controllers\Controller;
use App\Mappers\Reports\JLRContributionMapper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class JLRContributionsController extends Controller
{
    //
    private $mapper;
    private $single;
    private $sorted;

    public $months = array( 
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    );

    public function __construct(JLRContributionMapper $mapper,Contribution $single,ContributionSorted $sorted)
    {
        $this->mapper = $mapper;
        $this->single = $single;
        $this->sorted = $sorted;
    }

    public function index()
    {
        return view('app.reports.jlr-contribution.index');
    }

    public function fy()
    {
        $result =  $this->mapper->yearList();

        return response()->json($result);
    }

    public function webByType(Request $request)
    {

        $label = $this->months[$request->month] .' '. $request->year;
        $result = $this->mapper->generate($request->year,$request->month,$request->emp_level);
        $type = $request->type;

        $changes = $this->mapper->getChanges($request->year,$request->month,$request->emp_level,$type);

        /*
        $deleted = DB::select("	
            SELECT DISTINCT employees.biometric_id,lastname,firstname,'Deleted' as whathappened FROM payrollregister_posted_s 
            inner join employees on payrollregister_posted_s.biometric_id = employees.biometric_id
            inner join payroll_period on period_id = payroll_period.id
            where month(payroll_period.date_from) = 10 
            and year(payroll_period.date_from) = 2026 
            and employees.biometric_id not in (
                SELECT biometric_id FROM payrollregister_posted_s 
                INNER JOIN payroll_period ON period_id = payroll_period.id
                WHERE MONTH(payroll_period.date_from) = 11 AND YEAR(payroll_period.date_from) = 2026
            );
        ");

        */

        return view('app.reports.jlr-contribution.table-by-type',[  
            'locations' => $result, 
            'label' => $label,
            'type' => $type,'src' => $request->emp_level,
            'changes' => $changes
        ]);
    }

    public function excelByType(Request $request)
    {
       
        $label = $this->months[$request->month] .' '. $request->year;
        $result = $this->mapper->generate($request->year,$request->month,$request->emp_level);
        $type = $request->type;

      

        $this->single->setValues($result,$label,$type,$request->emp_level);
        return Excel::download($this->single,'Contribution '.$request->emp_level.' '.$label.'.xlsx');

    }

    public function excelByTypeS(Request $request)
    {
        $label = $this->months[$request->month] .' '. $request->year;
        $result = $this->mapper->generateS($request->year,$request->month,$request->emp_level);
        $type = $request->type;

        $this->sorted->setValues($result,$label,$type,$request->emp_level);
        return Excel::download($this->sorted,'Contribution '.$request->emp_level.' '.$label.'.xlsx');
    }

}
