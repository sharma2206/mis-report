<?php

namespace Tests\Feature;

use App\Exports\BRMExport;
use App\Models\BillItem;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Tests\TestCase;

class BrmExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_er_and_ip_rows_credit_the_admission_doctor(): void
    {
        $scope = ['branch' => 'chromepet', 'admission_date' => '2026-11-30'];
        ErAdmission::create($scope + [
            'admission_no' => 'ER-1',
            'doctor_name' => 'ER Doctor',
            'doctor_speciality' => 'Emergency',
        ]);
        IpAdmission::create($scope + ['admission_no' => 'IP-1', 'admitting_doctor' => 'Earlier Record']);
        IpAdmission::create($scope + [
            'admission_no' => 'IP-1',
            'admitting_doctor' => 'IP Doctor',
            'admitting_doctor_speciality' => 'Surgery',
            'discharge_date' => '2026-12-01 23:59:59',
        ]);
        IpAdmission::create($scope + [
            'admission_no' => 'IP-UNBILLED',
            'admitting_doctor' => 'Unbilled Doctor',
            'discharge_date' => '2026-12-01',
        ]);
        IpAdmission::create($scope + [
            'admission_no' => 'IP-NEXT-DAY',
            'admitting_doctor' => 'Unbilled Doctor',
            'discharge_date' => '2026-12-02',
        ]);
        BillItem::factory()->forBranch('chromepet')->forDate('2026-11-30')->create([
            'treating_doctor' => 'Dr. Historical Consultant',
            'treating_doctor_speciality' => 'Cardiology',
        ]);

        foreach ([
            ['ER', 'ER-1', null, null, 'Sale', 100],
            ['ER', 'ER-1', 'Treating Doctor', 'IBR TARIFF', 'Sale', 40],
            ['IP', 'IP-1', 'Treating Doctor', null, 'Sale', 500],
            ['IP', 'IP-1', 'Second Treating Doctor', null, 'Active', 200],
            ['IP', 'IP-1', 'Treating Doctor', null, 'Refund', -50],
            ['IP', 'IP-2', 'Treating Doctor', null, 'Sale', 300],
            ['OP', 'OP-1', 'Treating Doctor', null, 'Sale', 75, 3],
            ['OP', 'OP-1', 'Treating Doctor', null, 'Refund', -25, -1],
            ['OP', 'OP-2', 'Treating Doctor', null, 'Sale', 100, 2, 'Dr. Consultant'],
            ['OP', 'OP-3', 'Dr. Consultant', null, 'Sale', 25, 1, 'Consultation Fee'],
            ['OP', 'OP-4', 'Treating Doctor', null, 'Sale', 50, 1, 'Dr. Historical Consultant'],
        ] as $bill) {
            [$kind, $visit, $doctor, $payer, $status, $amount] = $bill;
            BillItem::factory()->forBranch('chromepet')->forDate('2026-12-01')->create([
                'patient_type' => $kind,
                'visit_id' => $visit,
                'treating_doctor' => $doctor,
                'treating_doctor_speciality' => 'Medicine',
                'payer_name' => $payer,
                'service_type' => $kind === 'OP' ? 'OP Consultation' : 'Pathology',
                'service_item_name' => $bill[7] ?? null,
                'status' => $status,
                'net_amount' => $amount,
                'quantity' => $bill[6] ?? 1,
            ]);
        }

        [$erip, , $consultations] = (new BRMExport('chromepet', '2026-12-01', '2026-12-01', false))->sheets();
        $rows = collect(array_slice($erip->array(), 2))->keyBy(fn ($row) => $row[0]);
        $this->assertEquals(['ER Doctor', 'Emergency', 1, '', 100, 100, '', '', 100], $rows['ER Doctor']);
        $this->assertEquals(['IP Doctor', 'Surgery', '', 1, '', '', 650, 650, 650], $rows['IP Doctor']);
        $this->assertEquals(['Treating Doctor', 'Medicine', '', '', '', '', 300, 300, 300], $rows['Treating Doctor']);
        $this->assertEquals(['Unbilled Doctor', '', '', 1, '', '', '', '', ''], $rows['Unbilled Doctor']);
        $this->assertEquals(['Grand Total', '', 1, 2, 100, 100, 950, 950, 1050], $rows['Grand Total']);
        $consultationRows = collect(array_slice($consultations->array(), 2))->keyBy(fn ($row) => $row[0]);
        $this->assertEquals(['Dr. Consultant', 'Medicine', 3, 125], $consultationRows['Dr. Consultant']);
        $this->assertEquals(['Dr. Historical Consultant', 'Cardiology', 1, 50], $consultationRows['Dr. Historical Consultant']);
        $this->assertEquals(['Treating Doctor', 'Medicine', 2, 50], $consultationRows['Treating Doctor']);

        $ibrSheets = (new BRMExport('chromepet', '2026-12-01', '2026-12-01', true))->sheets();
        $this->assertCount(1, $ibrSheets);
        [$ibr] = $ibrSheets;
        $this->assertEquals(['ER Doctor', 'Emergency', 1, 40, 40, 40], $ibr->array()[2]);
    }

    public function test_exported_tables_use_reference_workbook_style(): void
    {
        foreach ([['chromepet', false], ['chromepet', true], ['oragadam', null]] as [$branch, $ibr]) {
            $path = tempnam(sys_get_temp_dir(), 'brm-test-');
            try {
                file_put_contents($path, Excel::raw(new BRMExport($branch, '2026-12-01', '2026-12-20', $ibr), \Maatwebsite\Excel\Excel::XLSX));
                $book = IOFactory::createReader('Xlsx')->load($path);
                $this->assertCount($ibr ? 1 : 3, $book->getAllSheets());
                foreach ($book->getAllSheets() as $sheet) {
                    $lastRow = $sheet->getHighestRow();
                    $this->assertContains('A1:A2', $sheet->getMergeCells());
                    $this->assertContains("A{$lastRow}:B{$lastRow}", $sheet->getMergeCells());
                    $this->assertSame('D9E2F3', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
                    $this->assertSame('D9E2F3', $sheet->getStyle("A{$lastRow}")->getFill()->getStartColor()->getRGB());
                    $this->assertSame(Border::BORDER_THIN, $sheet->getStyle('A1')->getBorders()->getTop()->getBorderStyle());
                }
                $book->disconnectWorksheets();
            } finally {
                unlink($path);
            }
        }
    }
}
