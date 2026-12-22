# Security changes, December 2026

## Who can do what

| Action | Right needed |
| --- | --- |
| Search, save, activate or delete models (`ajaxHandler.php`) | Project design |
| Load the active model (`loadActive`) | Any project user |
| Save a result (`saveRecord`) | View & edit on the form of each field sent, plus "Create records" for a new record. An existing record must be in the user's Data Access Group. |

- REDCap itself shows the module's menu pages only to users with design rights. To open "Run Active Model" to others, the module has to
  override `redcap_module_link_check_display()`. The rights above already work for that.
- A new record saved by a user in a Data Access Group is put in that group.
- Form rights are read with `UserRights::hasDataViewingRights()`. REDCap stores 128 for "no access" and 130 or 138 for "view & edit"
  since the per-form delete right exists; 0 to 3 are the old values.

## Loading the active model

- `loadActive` puts the stored files back in REDCap's temp folder. It downloads nothing and does not change the active model.
- A model that was activated before this update has no verified script and is not served. The page then shows "Activate again" to
  designers and a short note to everybody else.

## PHP 8

The page did not open on PHP 8 (`array_key_exists()` on an object). Fixed in `REDCapJsRenderer.php`.

## Tests (local REDCap 17.6.7, PHP 8.3, fake project and fake model)

- Browser, designer: script, model and weight file load, a result is saved, saving again keeps the record ID.
- Browser: the "Activate again" notice at 1280 and 390 px, and its error message.
- Save rights: edit on the form, edit missing on another form, no access (128), no "Create records", other group, own group.
- Not tested: a real download from GitHub and a real prediction.
