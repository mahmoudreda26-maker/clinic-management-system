<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ClinicTestSeeder;

class AppointmentSeeder extends ClinicTestSeeder
{
    public function run(): void
    {
        $smileReception = $this->user('karim.reception@smile-demo.test', ClinicSeeder::SMILE_ID, 'receptionist');
        $smileP1 = $this->patient('10000000000001', ClinicSeeder::SMILE_ID);
        $smileP2 = $this->patient('10000000000002', ClinicSeeder::SMILE_ID);
        $smileP3 = $this->patient('10000000000003', ClinicSeeder::SMILE_ID);
        $smileP4 = $this->patient('10000000000004', ClinicSeeder::SMILE_ID);
        $smileP5 = $this->patient('10000000000005', ClinicSeeder::SMILE_ID);
        $this->appointment($smileReception, $smileP1, '2027-01-05', '09:00', '500.00', 'pending');
        $this->appointment($smileReception, $smileP2, '2027-01-05', '10:00', '650.00', 'pending');
        $this->appointment($smileReception, $smileP3, '2027-01-05', '11:00', '450.00', 'in_consultation');
        $this->appointment($smileReception, $smileP4, '2027-01-05', '12:00', '300.00', 'cancelled');
        $this->appointment($smileReception, $smileP5, '2027-01-05', '13:00', '400.00', 'checked_in');
        $this->appointment($smileReception, $smileP5, '2027-01-05', '14:00', '400.00', 'pending');

        $shifaReception = $this->user('youssef.reception@shifa-demo.test', ClinicSeeder::SHIFA_ID, 'receptionist');
        $shifaP1 = $this->patient('10000000000006', ClinicSeeder::SHIFA_ID);
        $shifaP2 = $this->patient('10000000000007', ClinicSeeder::SHIFA_ID);
        $shifaP3 = $this->patient('10000000000008', ClinicSeeder::SHIFA_ID);
        $shifaP4 = $this->patient('10000000000009', ClinicSeeder::SHIFA_ID);
        $shifaP5 = $this->patient('10000000000010', ClinicSeeder::SHIFA_ID);
        $this->appointment($shifaReception, $shifaP1, '2027-01-06', '09:00', '550.00', 'pending');
        $this->appointment($shifaReception, $shifaP2, '2027-01-06', '10:00', '700.00', 'pending');
        $this->appointment($shifaReception, $shifaP3, '2027-01-06', '11:00', '480.00', 'in_consultation');
        $this->appointment($shifaReception, $shifaP4, '2027-01-06', '12:00', '350.00', 'cancelled');
        $this->appointment($shifaReception, $shifaP5, '2027-01-06', '13:00', '420.00', 'checked_in');
        $this->appointment($shifaReception, $shifaP5, '2027-01-06', '14:00', '420.00', 'pending');

        $careReception = $this->user('amr.reception@careplus-demo.test', ClinicSeeder::CARE_ID, 'receptionist');
        $careP1 = $this->patient('10000000000011', ClinicSeeder::CARE_ID);
        $careP2 = $this->patient('10000000000012', ClinicSeeder::CARE_ID);
        $careP3 = $this->patient('10000000000013', ClinicSeeder::CARE_ID);
        $careP4 = $this->patient('10000000000014', ClinicSeeder::CARE_ID);
        $careP5 = $this->patient('10000000000015', ClinicSeeder::CARE_ID);
        $this->appointment($careReception, $careP1, '2027-01-07', '09:00', '600.00', 'pending');
        $this->appointment($careReception, $careP2, '2027-01-07', '10:00', '750.00', 'pending');
        $this->appointment($careReception, $careP3, '2027-01-07', '11:00', '520.00', 'in_consultation');
        $this->appointment($careReception, $careP4, '2027-01-07', '12:00', '320.00', 'cancelled');
        $this->appointment($careReception, $careP5, '2027-01-07', '13:00', '460.00', 'checked_in');
        $this->appointment($careReception, $careP5, '2027-01-07', '14:00', '460.00', 'pending');
    }
}
