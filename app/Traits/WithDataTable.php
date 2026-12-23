<?php

namespace App\Traits;

use Livewire\Attributes\Locked;
use Livewire\WithPagination;

trait WithDataTable
{
    use WithPagination;

    // =========================================================================
    // 🚀 LAYER 1: STRICT TYPING (Security & Predictability)
    // In variables ka type fix kar diya hai (string, array, bool, int).
    // Isse hacker array/string manipulation (Type-Juggling) nahi kar payega.
    // =========================================================================

    // Live search input me jo text type hoga, wo isme aayega
    public string $searchQuery = '';

    // Jo checkboxes select honge, unki IDs is array me store hongi
    public array $selectedRecords = [];

    // "Select All Records" button click hua hai ya nahi, ye uska track rakhega
    public bool $isAllRecordsSelected = false;

    // 🚀 NEW: Har page par kitne records dikhane hain (Default 10)
    // Kisi bhi component me isko override kar sakte hain (e.g., public int $recordsPerPage = 25;)
    public int $recordsPerPage = 10;

    // =========================================================================
    // 🚀 LAYER 2: #[Locked] ATTRIBUTE (Frontend Tampering Protection)
    // Ye table ki unique ID hai. #[Locked] lagane se browser (Frontend) isko
    // change nahi kar sakta. Agar koi inspect element se change karega toh
    // Livewire "Corrupt Payload" error dekar hack rok dega.
    // =========================================================================
    #[Locked]
    public string $tableInstanceId;

    /**
     * 🚀 Table ke load hote hi usko ek unique ID assign karna.
     * Ise component ke mount() me call karna hai. Agar ek page par 2 tables
     * honge, toh dono ki ID alag hogi aur aapas me conflict nahi karenge.
     */
    public function mountWithDataTable(?string $customId = null): void
    {
        // Custom ID pass ki hai toh wo lo, warna random cryptographically secure ID banao
        $this->tableInstanceId = $customId ?? 'tbl_'.bin2hex(random_bytes(4));
    }

    /**
     * 🚀 LAYER 3: REAL-TIME SANITIZATION (XSS & SQL Injection Protection)
     * Jaise hi user search bar me kuch type karega, ye magic method automatically chalega.
     */
    public function updatedSearchQuery($value): void
    {
        // 1. HTML aur script tags ko hata do (Cross-Site Scripting se bachne ke liye)
        $cleanString = strip_tags((string) $value);

        // 2. Sirf safe characters allow karo (Alphabets, numbers, spaces, @, -, _, .)
        // Emoji ya dangerous SQL characters automatically remove ho jayenge
        $cleanString = preg_replace('/[^a-zA-Z0-9\s@\.\-_]/', '', $cleanString);

        // 3. Database par load na pade isliye max 50 characters ki limit set kardi
        $this->searchQuery = trim(substr($cleanString, 0, 50));

        // 4. 🚀 SMART UX: Kuch bhi search karne par hamesha Page 1 par wapas aao
        // Taaki agar user Page 2 par hai, toh bhi usko poore database me se search results milein
        $this->resetPage('page_'.$this->tableInstanceId);
    }

    /**
     * 🚀 Universal method: Selection ko khali (reset) karne ke liye.
     * Isko hum tab call karenge jab user records ko Delete, Export ya Status update
     * kar chuka ho, taaki operation ke baad saare checkboxes uncheck ho jayein.
     */
    public function clearSelectedRecords(): void
    {
        $this->selectedRecords = [];
        $this->isAllRecordsSelected = false;
    }

    /**
     * 🚀 Select All (Across all pages) Logic.
     * Jab user "Select All 500 Records" dabayega, toh base component Database se
     * saari IDs fetch karke is function ko dega.
     */
    public function selectAllRecordsAcrossPages(array $allIdsArray): void
    {
        $this->isAllRecordsSelected = true;

        // Security check: Har aane wali ID ko strictly 'string' me convert kar do
        $this->selectedRecords = array_map('strval', $allIdsArray);
    }

    // =========================================================================
    // 🚀 NEW: MASTER RESET (Global Fallback Method)
    // Ye function ab har Widget me available hoga. Agar kisi Widget (jaise Merchants)
    // ko apne custom filters reset karne hain, toh wo apni Class file me is function
    // ka naam (resetFilters) likh kar ise override kar sakta hai.
    // =========================================================================
    public function resetFilters(): void
    {
        // 1. Default properties clear karo
        $this->reset(['searchQuery']);
        $this->clearSelectedRecords();

        // 2. Pagination Page 1 par bhejo
        $this->resetPage('page_'.$this->tableInstanceId);

        // 3. Success notification
        $this->dispatch('notify-toast', title: 'Layout Reset', message: 'Table layout and search cleared successfully.', type: 'info');
    }
}
