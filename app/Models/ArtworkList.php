<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ArtworkList extends Model
{
    use HasFactory;

    protected $fillable = [
        'pictufy_id',
        'name',
        'slug',
        'cover',
        'custom_cover_path', 
        'custom_banner_path', // Προστέθηκε το πεδίο του banner
        'description',
        'custom_description', 
        'last_change',
    ];

    // Κάνουμε append τα νέα attributes για να είναι διαθέσιμα στο JSON (Vue)
    protected $appends = ['resolved_cover', 'resolved_description', 'resolved_banner'];

    /**
     * Όταν διαγράφεται μια λίστα (π.χ. επειδή σβήστηκε στο Pictufy),
     * καθαρίζουμε τα custom αρχεία και τις συσχετίσεις με έργα.
     */
    protected static function booted()
    {
        static::deleting(function (ArtworkList $list) {
            foreach (['custom_cover_path', 'custom_banner_path'] as $field) {
                if ($list->{$field}) {
                    Storage::disk('public')->delete($list->{$field});
                }
            }

            $list->artworks()->detach();
        });
    }

    /**
     * Επιστρέφει το custom banner (αν υπάρχει).
     */
    public function getResolvedBannerAttribute()
    {
        if ($this->custom_banner_path) {
            return Storage::url($this->custom_banner_path);
        }
        return null;
    }

    /**
     * Επιστρέφει το custom εξώφυλλο (αν υπάρχει) ή το προεπιλεγμένο.
     */
    public function getResolvedCoverAttribute()
    {
        if ($this->custom_cover_path) {
            return Storage::url($this->custom_cover_path);
        }
        return $this->cover;
    }

    /**
     * Επιστρέφει την custom περιγραφή (αν υπάρχει) ή την προεπιλεγμένη.
     */
    public function getResolvedDescriptionAttribute()
    {
        return $this->custom_description ?? $this->description;
    }

    // Many-to-Many relationship with projects
    public function artworks()
    {
        return $this->belongsToMany(Artwork::class, 'artwork_artwork_list')
                    ->withPivot('sort_order')
                    ->orderByPivot('sort_order', 'asc');
    }
}