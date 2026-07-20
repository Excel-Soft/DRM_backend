<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Server;
use App\Models\Registry;
use App\Models\HostingPackage;
use App\Models\Sell;
use App\Models\SellProduct;
use App\Models\DomainBackup;
use App\Models\Company;

class DomainHostingController extends Controller
{
    // --- Servers ---
    public function getServers()
    {
        return response()->json(Server::orderBy('server_id', 'desc')->get());
    }

    public function storeServer(Request $request)
    {
        $request->validate([
            'title' => 'required',
            'space' => 'required|numeric',
            'year' => 'required|numeric',
        ]);
        
        $server = Server::create([
            'title' => $request->title,
            'server_name' => $request->server_name,
            'space' => $request->space,
            'year' => $request->year,
            'buying_date' => $request->buying_date,
        ]);
        
        return response()->json(['message' => 'Server Added', 'data' => $server]);
    }

    public function destroyServer($id)
    {
        Server::destroy($id);
        return response()->json(['message' => 'Server Deleted']);
    }

    // --- Registries ---
    public function getRegistries()
    {
        return response()->json(Registry::orderBy('registry_id', 'desc')->get());
    }

    public function storeRegistry(Request $request)
    {
        $request->validate(['title' => 'required']);
        $registry = Registry::create(['title' => $request->title]);
        return response()->json(['message' => 'Registry Added', 'data' => $registry]);
    }

    public function destroyRegistry($id)
    {
        Registry::destroy($id);
        return response()->json(['message' => 'Registry Deleted']);
    }

    // --- Packages ---
    public function getPackages()
    {
        return response()->json(HostingPackage::orderBy('pack_id', 'desc')->get());
    }

    public function storePackage(Request $request)
    {
        $request->validate([
            'title' => 'required',
            'space' => 'required|numeric',
        ]);
        $package = HostingPackage::create(['title' => $request->title, 'space' => $request->space]);
        return response()->json(['message' => 'Package Added', 'data' => $package]);
    }

    public function destroyPackage($id)
    {
        HostingPackage::destroy($id);
        return response()->json(['message' => 'Package Deleted']);
    }

    // --- Domains (Sell) ---
    public function getDomains()
    {
        $sells = Sell::with(['company', 'products'])->orderBy('id', 'desc')->get();
        // Transform data
        $transformed = $sells->map(function ($sell) {
            $domain = $sell->products->where('pro_type', 'domain')->first();
            $hosting = $sell->products->where('pro_type', 'hosting')->first();
            $ssl = $sell->products->where('pro_type', 'ssl')->first();

            return [
                'id' => $sell->id,
                'company_name' => $sell->company ? $sell->cname : 'N/A', // fallback
                'com_id' => $sell->com_id,
                'domain_name' => $sell->domain_name,
                'domain' => $domain,
                'hosting' => $hosting,
                'ssl' => $ssl,
                'reg_date' => $sell->reg_date,
            ];
        });
        
        return response()->json($transformed);
    }

    public function storeDomain(Request $request)
    {
        $request->validate([
            'com_id_products' => 'required',
            'domainName' => 'required',
            'fdate' => 'required|date',
            'adate' => 'required|date',
            'username' => 'required',
            'password' => 'required',
        ]);

        $sell = Sell::create([
            'com_id' => $request->com_id_products,
            'domain_name' => $request->domainName,
            'username' => $request->username,
            'passowrd' => $request->password,
            'reg_date' => date('Y-m-d')
        ]);

        // Add Domain Product
        if ($request->registry) {
            SellProduct::create([
                'sell_id' => $sell->id,
                'pro_type' => 'domain',
                'key_id' => $request->registry,
                'start_date' => $request->fdate,
                'end_date' => $request->adate,
                'last_expire' => $request->adate
            ]);
        }

        // Add Hosting Product
        if ($request->hostingServer) {
            SellProduct::create([
                'sell_id' => $sell->id,
                'pro_type' => 'hosting',
                'key_id' => $request->hostingServer,
                'server_type' => $request->package ?? 0,
                'start_date' => $request->fdate,
                'end_date' => $request->adate,
                'last_expire' => $request->adate
            ]);
        }

        // Add SSL Product
        if ($request->ssl) {
            SellProduct::create([
                'sell_id' => $sell->id,
                'pro_type' => 'ssl',
                'key_id' => 1,
                'start_date' => $request->fdate,
                'end_date' => $request->adate,
                'last_expire' => $request->adate
            ]);
        }

        return response()->json(['message' => 'Domain Added']);
    }

    // --- Backups ---
    public function getBackups()
    {
        return response()->json(DomainBackup::orderBy('id', 'desc')->get());
    }

    public function storeBackup(Request $request)
    {
        $request->validate([
            'domain_name' => 'required',
        ]);
        
        $backup = DomainBackup::create([
            'domain_name' => $request->domain_name,
            'web_type' => $request->web_type,
            'server_link' => $request->server_link,
            'domain_detail' => $request->domain_detail,
            'create_at' => now(),
            'user_id' => auth()->id() ?? 0
        ]);

        return response()->json(['message' => 'Backup Added', 'data' => $backup]);
    }

    public function destroyBackup($id)
    {
        DomainBackup::destroy($id);
        return response()->json(['message' => 'Backup Deleted']);
    }
}
