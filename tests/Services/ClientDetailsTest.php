<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Services\ClientDetails;
use ResellerBill\Tests\DbTestCase;

final class ClientDetailsTest extends DbTestCase
{
    private const OK = ['phone' => '+234 801 234 5678', 'address' => '12 Allen Avenue', 'city' => 'Ikeja', 'state' => 'Lagos', 'country' => 'Nigeria', 'accept_terms' => '1'];

    public function testGoodDetailsPassAndEachMissingPieceIsNamed(): void
    {
        $this->assertSame('', ClientDetails::validate(self::OK, true)['error']);
        foreach (['phone' => 'phone number', 'address' => 'street address', 'city' => 'city', 'state' => 'state', 'country' => 'country'] as $k => $word) {
            $err = ClientDetails::validate([$k => ''] + self::OK, true)['error'];
            $this->assertTrue(str_contains(strtolower($err), $word), "$k: $err");
        }
        $this->assertTrue(str_contains(ClientDetails::validate(['phone' => 'abc'] + self::OK, false)['error'], 'phone'));
        $this->assertTrue(str_contains(ClientDetails::validate(['phone' => '12345'] + self::OK, false)['error'], 'phone'));
    }

    public function testTermsMustBeTickedOnlyWhenTermsExist(): void
    {
        $no = ['accept_terms' => ''] + self::OK;
        $this->assertTrue(str_contains(ClientDetails::validate($no, true)['error'], 'terms'));
        $this->assertSame('', ClientDetails::validate($no, false)['error']);
    }

    public function testAddressTextAndANonLoggedInOrderNeverOverwritesExistingDetails(): void
    {
        $this->assertSame("12 Allen Avenue\nIkeja, Lagos\nNigeria", ClientDetails::addressText(self::OK));
        $db = $this->freshDb();
        $id = $db->insert("INSERT INTO clients (email, name) VALUES ('a@x.com', 'A')");
        $v = ClientDetails::validate(self::OK, false)['values'];
        ClientDetails::save($db, $id, $v, true); // empty record: filled
        $this->assertSame('Ikeja', $db->value('SELECT city FROM clients WHERE id = ?', [$id]));
        ClientDetails::save($db, $id, ['phone' => '+234 999 999 9999', 'address' => 'Hacked', 'city' => 'X', 'state' => 'X', 'country' => 'X'], true);
        $this->assertSame('Ikeja', $db->value('SELECT city FROM clients WHERE id = ?', [$id]), 'a stranger cannot overwrite');
        ClientDetails::save($db, $id, ['phone' => '+234 999 999 9999', 'address' => 'New', 'city' => 'Abuja', 'state' => 'FCT', 'country' => 'Nigeria'], false); // the logged-in owner can
        $this->assertSame('Abuja', $db->value('SELECT city FROM clients WHERE id = ?', [$id]));
    }

    public function testAdminEditNeedsOnlyNameAndEmailAndTidiesInput(): void
    {
        $r = ClientDetails::validateEdit(['name' => '  Ada  Okonkwo ', 'email' => ' ADA@Example.COM ']);
        $this->assertSame([], $r['errors']);
        $this->assertSame('Ada Okonkwo', $r['values']['name']);
        $this->assertSame('ada@example.com', $r['values']['email']);
        $this->assertSame('', $r['values']['phone']);
        $bad = ClientDetails::validateEdit(['name' => '', 'email' => 'nope', 'phone' => 'abc']);
        $this->assertSame(['name', 'email', 'phone'], array_keys($bad['errors']));
    }
}
