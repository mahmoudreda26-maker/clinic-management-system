# Frontend API Documentation

This document describes the routes registered in `routes/api.php` and follows each request through its current Form Request, Service, Controller, and API Resource. It does not describe unregistered controller methods or hypothetical endpoints.

## 1. API Overview

### Base URL and headers

The API route prefix is `/api`. Set `API_BASE_URL` to the deployed application origin plus `/api`; the host and deployment path are environment-specific and are not fixed in this repository.

For JSON requests, send:

```http
Accept: application/json
Content-Type: application/json
```

For protected routes, also send:

```http
Authorization: Bearer <sanctum-token>
```

### Authentication and tenancy

`POST /api/auth/login` accepts email and password and returns a Laravel Sanctum personal access token. Send the returned token as a Bearer token on protected routes. `POST /api/auth/logout` deletes the current token. A token sent after logout should no longer authenticate.

The `tenant` middleware obtains `clinic_id` from the authenticated user's database record and initializes `TenantContext`. Clients must not choose a tenant by sending `clinic_id`; tenant-scoped services query by the trusted current clinic. Record IDs from a different clinic are generally hidden as `404`.

### Standard response envelopes

Successful non-paginated controller responses use:

```json
{"success":true,"message":"...","data":{}}
```

Successful paginated responses use `success`, `message`, `data` (the resource array), `meta`, and `links` at the top level. Laravel validation errors normally return HTTP `422` with `message` and `errors`. Authentication/role/tenant middleware return `401` or `403`; depending on the layer, error envelopes are either `{ "message": "..." }` or `{ "success": false, "message": "..." }`. Service exceptions such as `404` and `409` use Laravel's exception response, generally `{ "message": "..." }`.

There is no application-wide API exception envelope beyond `ApiResponse`'s successful responses and its explicit auth/role responses.

### Pagination

Only appointment and staff lists are paginated. `GET /api/appointments` uses 15 rows per page; `GET /api/users` uses 10. Laravel's `page` query parameter selects a page. The response has top-level `meta` and `links` because the controller's `paginated()` helper unwraps the resource collection pagination response.

## 2. Route Inventory

`php artisan route:list --path=api -v` reports **26 routes**.

| Module | Method | Endpoint | Action | Middleware / role | Request validation | Success |
|---|---|---|---|---|---|---|
| Authentication | POST | `/api/auth/login` | `AuthController@login` | `throttle:login` (5/minute per lowercase email + IP); public | `LoginRequest` | 200 |
| Authentication | GET | `/api/auth/me` | `AuthController@me` | `auth:sanctum`, `tenant`; any active role | none | 200 |
| Authentication | POST | `/api/auth/logout` | `AuthController@logout` | `auth:sanctum`, `tenant`; any active role | none | 200 |
| Patients | GET | `/api/patients` | `PatientController@getAllPatients` | auth, tenant, `role:owner` | none | 200 |
| Patients | GET | `/api/patients/{patientId}` | `PatientController@getPatientById` | auth, tenant, owner | none | 200 |
| Patients | POST | `/api/patients` | `PatientController@createPatient` | auth, tenant, owner | `StorePatientRequest` | 200 |
| Patients | PUT | `/api/patients/{patientId}` | `PatientController@updatePatient` | auth, tenant, owner | `UpdatePatientRequest` | 200 |
| Patients | DELETE | `/api/patients/{patientId}` | `PatientController@deletePatient` | auth, tenant, owner | none | 200 |
| Clinic & Staff | GET | `/api/users` | `UserManagementController@getAllUsers` | auth, tenant, owner | none | 200, paginated |
| Clinic & Staff | GET | `/api/users/{userId}` | `UserManagementController@getUserById` | auth, tenant, owner | none | 200 |
| Clinic & Staff | POST | `/api/users` | `UserManagementController@createUser` | auth, tenant, owner | `StoreUserManagementRequest` | 201 |
| Clinic & Staff | PUT | `/api/users/{userId}` | `UserManagementController@updateUser` | auth, tenant, owner | `UpdateUserManagementRequest` | 200 |
| Clinic & Staff | DELETE | `/api/users/{userId}` | `UserManagementController@deleteUser` | auth, tenant, owner | none | 200 |
| Appointments | GET | `/api/appointments` | `AppointmentController@getAllAppointments` | auth, tenant, `role:owner,receptionist` | none | 200, paginated |
| Appointments | GET | `/api/appointments/{appointmentId}` | `AppointmentController@getAppointmentId` | auth, tenant, owner/receptionist | none | 200 |
| Appointments | POST | `/api/appointments` | `AppointmentController@createAppointment` | auth, tenant, owner/receptionist | `StoreAppointmentRequest` | 201 |
| Appointments | PUT | `/api/appointments/{appointmentId}` | `AppointmentController@updateAppointment` | auth, tenant, owner/receptionist | `UpdateAppointmentRequest` | 200 |
| Appointments | DELETE | `/api/appointments/{appointmentId}` | `AppointmentController@deleteAppointment` | auth, tenant, owner/receptionist | none | 200 |
| Consultations | POST | `/api/consultations` | `ConsultationController@store` | auth, tenant, `role:doctor` | `StoreConsultationRequest` | 201 |
| Consultations | GET | `/api/consultations/{consultationId}` | `ConsultationController@show` | auth, tenant, doctor | none | 200 |
| Consultations | PATCH | `/api/consultations/{consultationId}` | `ConsultationController@update` | auth, tenant, doctor | `UpdateConsultationRequest` | 200 |
| Consultations | POST | `/api/consultations/{consultationId}/complete` | `ConsultationController@complete` | auth, tenant, doctor | no body | 200 |
| Prescriptions | POST | `/api/consultations/{consultationId}/prescription` | `PrescriptionController@store` | auth, tenant, doctor | `StorePrescriptionRequest` | 201 |
| Prescriptions | GET | `/api/consultations/{consultationId}/prescription` | `PrescriptionController@show` | auth, tenant, doctor | none | 200 |
| Prescriptions | PATCH | `/api/prescriptions/{prescriptionId}` | `PrescriptionController@update` | auth, tenant, doctor | `UpdatePrescriptionRequest` | 200 |
| Invoices | POST | `/api/invoices` | `InvoiceController@store` | auth, tenant, `role:owner,receptionist` | `StoreInvoiceRequest` | 201 |

The `auth` shorthand in the table means `auth:sanctum`. Routes with `tenant` also require the user to have a `clinic_id`; `CheckRole` rejects inactive accounts with 403. There are no registered clinic CRUD, payment, PDF, or print endpoints.

## 3. Modules and Endpoint Details

Samples use illustrative values. Object keys and response envelopes follow the active Resources. For resource fields, omitted `whenLoaded()` relations are not returned; these routes' Services eager-load the relations shown below.

### Authentication

#### Login — `POST /api/auth/login`

**Controller / validation / resource:** `AuthController@login`; `LoginRequest`; `UserResource` for `data.user`.

**Request:** `email` (required valid email string), `password` (required string).

**Success (200):**

```json
{"success":true,"message":"تم تسجيل الدخول بنجاح.","data":{"user":{"id":"10000000-0000-4000-8000-000000000001","clinic_id":"20000000-0000-4000-8000-000000000001","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"name":"Mona Hassan","email":"mona@example.test","phone":"01000000001","role":"owner","specialty":null,"is_active":true},"token":"<sanctum-token>","token_type":"Bearer"}}
```

**Errors:** 401 for invalid credentials, inactive account, or no clinic assignment; 422 invalid body; 429 after the configured five attempts per minute per email/IP key.

#### Current user — `GET /api/auth/me`

**Controller / resource:** `AuthController@me`; `UserResource`. No body.

**Success (200):**

```json
{"success":true,"message":"تم جلب بيانات المستخدم بنجاح.","data":{"id":"10000000-0000-4000-8000-000000000001","clinic_id":"20000000-0000-4000-8000-000000000001","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"name":"Mona Hassan","email":"mona@example.test","phone":"01000000001","role":"owner","specialty":null,"is_active":true}}
```

**Errors:** 401 unauthenticated; 403 account has no clinic. No role middleware is applied.

#### Logout — `POST /api/auth/logout`

**Controller:** `AuthController@logout`; no body or Resource.

**Success (200):** `{"success":true,"message":"تم تسجيل الخروج بنجاح.","data":null}`.

**Errors:** 401 unauthenticated; 403 account has no clinic. No role middleware is applied. It deletes the current Sanctum token.

### Patients

All patient routes require an active owner account and current-tenant ownership. The `PatientResource` returns `id`, `name`, `national_id`, `phone`, `clinic_id`, loaded `clinic {id,name}`, `created_at`, and `updated_at`.

#### List patients — `GET /api/patients`

No body or list query is defined. Uses `PatientResource::collection`; this endpoint returns an unpaginated array.

**Success (200):**

```json
{"success":true,"message":"Patients retrieved successfully","data":[{"id":"30000000-0000-4000-8000-000000000001","name":"Ahmed Mohamed","national_id":"29001011234567","phone":"01000000002","clinic_id":"20000000-0000-4000-8000-000000000001","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"created_at":"2026-12-20T10:00:00.000000Z","updated_at":"2026-12-20T10:00:00.000000Z"}]}
```

**Errors:** 401 unauthenticated; 403 wrong role, inactive account, or tenant missing.

#### Show patient — `GET /api/patients/{patientId}`

`patientId` is a UUID path parameter. Controller uses `PatientResource`.

**Success (200):** same complete patient object as the list item, wrapped in `data`.

**Errors:** 401, 403, 404 when ID is missing or outside the current clinic.

#### Create patient — `POST /api/patients`

**Validation:** `StorePatientRequest`. Body: `name` required string 3–255; `phone` required string max 20; `national_id` required, exactly 14 characters, and unique; `address` is nullable string max 255 only when the `patients.address` column exists, otherwise it is prohibited; `clinic_id` prohibited. The Service sets clinic from the authenticated user. In the current migration the `address` column does not exist, so clients must omit it. If an environment has that column, the Service persists it.

**Success (200):** a complete `PatientResource` object (the controller currently returns 200, not 201).

**Errors:** 401, 403, 422 invalid body, missing/null/wrong-length or duplicate national ID, or `address` submitted while the database column is absent.

#### Update patient — `PUT /api/patients/{patientId}`

**Validation:** `UpdatePatientRequest`. `name` optional but required when present, string 3–255; `phone` nullable string max 20; `national_id` optional but required and non-null when present, exactly 14 characters and unique except this patient; `address` is accepted only when the `patients.address` column exists; `clinic_id` prohibited. Body fields are optional.

**Success (200):** complete `PatientResource` object.

**Errors:** 401, 403, 404 outside tenant/not found, 422 validation/duplicate national ID.

#### Delete patient — `DELETE /api/patients/{patientId}`

No body. **Success (200):** `{"success":true,"message":"Patient deleted successfully","data":null}`.

**Errors:** 401, 403, 404 outside tenant/not found. Related database restrictions may also reject deletion; this is not translated to a module-specific conflict response.

### Clinic & Staff

There are no clinic-management routes. Staff routes manage `User` records and all require an active owner. `UserManagmentResource` returns `id`, `clinic_id`, `clinic {id,name}`, `name`, `username`, `email`, `phone`, `role`, `specialty`, `is_active`, `created_at`, and `updated_at`. Password, token, and syndicate card number are not returned.

#### List staff — `GET /api/users`

No body. 10 rows per page. **Success (200):** `data` is an array of complete staff resource objects, with top-level `meta` and `links` pagination fields.

```json
{"success":true,"message":"Users retrieved successfully","data":[{"id":"10000000-0000-4000-8000-000000000002","clinic_id":"20000000-0000-4000-8000-000000000001","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"name":"Dr. Karim Ali","username":"karim","email":"karim@example.test","phone":"01000000003","role":"doctor","specialty":"Dentistry","is_active":true,"created_at":"2026-12-20T10:00:00.000000Z","updated_at":"2026-12-20T10:00:00.000000Z"}],"meta":{"current_page":1,"from":1,"last_page":1,"path":"/api/users","per_page":10,"to":1,"total":1},"links":{"first":"/api/users?page=1","last":"/api/users?page=1","prev":null,"next":null}}
```

**Errors:** 401, 403.

#### Show staff — `GET /api/users/{userId}`

`userId` UUID; `UserManagmentResource` response is one complete staff object as above.

**Errors:** 401, 403, 404 when missing or not in current clinic.

#### Create staff — `POST /api/users`

**Validation:** `StoreUserManagementRequest`. Required: `name` string max 255; `username` string max 255 and globally unique; `email` valid and max 255 and globally unique; `phone` string max 20 and unique; `role` one of `owner`, `doctor`, `receptionist`; `password` string min 8; `is_active` boolean. Optional: `specialty`, `syndicate_card_number` nullable strings max 255. Tenant is assigned by Service, not client.

**Success (201):** complete `UserManagmentResource` object.

**Errors:** 401, 403, 422 validation/unique fields.

#### Update staff — `PUT /api/users/{userId}`

**Validation:** `UpdateUserManagementRequest`. Optional nullable: `name`, `username`, `email`, `phone`, `role`, `specialty`, `syndicate_card_number`, `password`, `is_active`; uniqueness rules ignore the target user. Password, if nonempty, is hashed by the Service. Tenant is not client-controlled.

**Success (200):** complete `UserManagmentResource` object.

**Errors:** 401, 403, 404, 422 validation/uniqueness.

#### Delete staff — `DELETE /api/users/{userId}`

No body. **Success (200):** `{"success":true,"message":"User deleted successfully","data":null}`.

**Errors:** 401, 403, 404. Database relationship constraints are not mapped to a specific module error.

### Appointments

Appointments are tenant-filtered. Lists paginate 15 rows. `AppointmentResource` includes IDs `id`, `clinic_id`, `patient_id`, `user_id`; loaded `clinic`, `patient`, and `created_by` summaries; `doctor` summary from the loaded consultation (null when there is no consultation/doctor); `appointment_date`, `appointment_time`, `consultation_fee`, `status`, and timestamps.

#### List appointments — `GET /api/appointments`

No body. **Success (200):** paginated envelope; each `data` item is the complete AppointmentResource object below.

```json
{"success":true,"message":"Appointments retrieved successfully","data":[{"id":"40000000-0000-4000-8000-000000000001","clinic_id":"20000000-0000-4000-8000-000000000001","patient_id":"30000000-0000-4000-8000-000000000001","user_id":"10000000-0000-4000-8000-000000000003","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"patient":{"id":"30000000-0000-4000-8000-000000000001","name":"Ahmed Mohamed"},"created_by":{"id":"10000000-0000-4000-8000-000000000003","name":"Sara Receptionist","role":"receptionist"},"doctor":{"id":"10000000-0000-4000-8000-000000000002","name":"Dr. Karim Ali","specialty":"Dentistry"},"appointment_date":"2026-12-25","appointment_time":"10:30:00","consultation_fee":"250.00","status":"in_consultation","created_at":"2026-12-20T10:00:00.000000Z","updated_at":"2026-12-20T10:00:00.000000Z"}],"meta":{"current_page":1,"from":1,"last_page":1,"path":"/api/appointments","per_page":15,"to":1,"total":1},"links":{"first":"/api/appointments?page=1","last":"/api/appointments?page=1","prev":null,"next":null}}
```

**Errors:** 401, 403.

#### Show appointment — `GET /api/appointments/{appointmentId}`

`appointmentId` UUID. **Success (200):** one complete AppointmentResource object as the list item above.

**Errors:** 401, 403, 404 missing or outside tenant.

#### Create appointment — `POST /api/appointments`

**Validation:** `StoreAppointmentRequest`. Required: `patient_id` UUID of a patient in current clinic; `appointment_date` date today or later; `appointment_time` format `HH:mm`; `consultation_fee` numeric, 0–2 decimal places, minimum 0. Optional `status`: `pending`, `checked_in`, `in_consultation`, or `cancelled`. `clinic_id` and `user_id` are prohibited; Service derives them.

**Success (201):** complete AppointmentResource. `doctor` is null until a consultation with a doctor exists.

**Errors:** 401, 403, 422 invalid input or patient not in clinic.

#### Update appointment — `PUT /api/appointments/{appointmentId}`

**Validation:** `UpdateAppointmentRequest`. Optional: `patient_id` UUID from current clinic; `appointment_date` nullable date today or later; `appointment_time` nullable `HH:mm`; `consultation_fee` nullable numeric 0–2 decimals/min 0; `status` nullable and among `pending`, `checked_in`, `in_consultation`, `cancelled`. `clinic_id` and `user_id` prohibited. Completion must use consultation completion.

**Success (200):** complete AppointmentResource.

**Errors:** 401, 403, 404; 409 when the appointment is already completed or an attempt is made to set status completed; 422 validation or foreign-clinic patient.

#### Delete appointment — `DELETE /api/appointments/{appointmentId}`

No body. **Success (200):** `{"success":true,"message":"Appointment deleted successfully","data":null}`.

**Errors:** 401, 403, 404. A restrictive FK may reject deletion when a consultation or invoice exists; the exception is not translated into a specific status by this endpoint.

### Consultations

Only the active doctor role is allowed. `ConsultationResource` returns IDs `id`, `clinic_id`, `appointment_id`, `patient_id`, `doctor_id`; clinic, patient and doctor summaries; appointment date/time/status; `diagnosis`, `notes`, `completed`, `completed_at`, and timestamps. These routes are doctor-only; diagnosis/notes are included in that doctor-authorized response.

#### Create consultation — `POST /api/consultations`

**Validation:** `StoreConsultationRequest`. Required `appointment_id` UUID in the current clinic; required nonblank `diagnosis` max 10,000; optional nullable `notes` max 20,000. `clinic_id`, `patient_id`, `doctor_id` prohibited. Doctor is authenticated user.

**Success (201):**

```json
{"success":true,"message":"Consultation created successfully","data":{"id":"50000000-0000-4000-8000-000000000001","clinic_id":"20000000-0000-4000-8000-000000000001","appointment_id":"40000000-0000-4000-8000-000000000001","patient_id":"30000000-0000-4000-8000-000000000001","doctor_id":"10000000-0000-4000-8000-000000000002","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"patient":{"id":"30000000-0000-4000-8000-000000000001","name":"Ahmed Mohamed"},"doctor":{"id":"10000000-0000-4000-8000-000000000002","name":"Dr. Karim Ali","specialty":"Dentistry"},"appointment":{"id":"40000000-0000-4000-8000-000000000001","appointment_date":"2026-12-25","appointment_time":"10:30:00","status":"in_consultation","completed_at":null},"diagnosis":"Seasonal allergy","notes":null,"completed":false,"completed_at":null,"created_at":"2026-12-20T10:00:00.000000Z","updated_at":"2026-12-20T10:00:00.000000Z"}}
```

**Errors:** 401, 403, 404 appointment unavailable in clinic; 409 appointment completed/cancelled or consultation already exists; 422 invalid body.

#### Show consultation — `GET /api/consultations/{consultationId}`

UUID path; no body. **Success (200):** complete ConsultationResource object as above.

**Errors:** 401, 403, 404 missing, another doctor, or another clinic.

#### Update consultation — `PATCH /api/consultations/{consultationId}`

**Validation:** `UpdateConsultationRequest`. Optional `diagnosis` nonblank string max 10,000; `notes` nullable string max 20,000. Ownership fields and `appointment_id` prohibited.

**Success (200):** complete ConsultationResource object, with updated diagnosis/notes.

**Errors:** 401, 403, 404, 409 completed consultation is read-only, 422 validation.

#### Complete consultation — `POST /api/consultations/{consultationId}/complete`

No body. Requires nonblank diagnosis. Marks the associated appointment `completed` and sets `completed_at`.

**Success (200):** complete ConsultationResource with `completed:true`, appointment status `completed`, and completion timestamp.

**Errors:** 401, 403, 404, 409 already completed or cancelled appointment, 422 missing diagnosis.

### Prescriptions

Prescription endpoints require an active doctor and a consultation owned by that doctor in the current clinic. `PrescriptionResource` includes `id`, `clinic_id`, `consultation_id`, loaded clinic summary, consultation summary (appointment ID, patient, doctor, appointment schedule/status), loaded `items`, and timestamps. Item resources include `id`, `clinic_id`, clinic summary, medication name, dose, frequency, duration, quantity string, and instructions.

The Service derives each item `clinic_id` from `TenantContext`; it is not client input.

#### Create prescription — `POST /api/consultations/{consultationId}/prescription`

**Validation:** `StorePrescriptionRequest`. Body has `items`, required array 1–100. Each item requires `medication_name`, `dose`, `frequency`, `duration`, `quantity` as strings max 255; optional nullable `instructions` string max 10,000. Client-supplied IDs, prescription/consultation/doctor/clinic IDs are prohibited.

**Success (201):** complete PrescriptionResource with created items.

**Errors:** 401, 403, 404 consultation inaccessible, 409 prescription already exists or consultation's appointment is completed, 422 invalid body.

#### Get prescription — `GET /api/consultations/{consultationId}/prescription`

No body. **Success (200):** complete PrescriptionResource with all items and loaded patient, doctor, clinic, and appointment summaries.

**Errors:** 401, 403, 404 consultation/prescription unavailable to doctor/current clinic.

#### Update prescription — `PATCH /api/prescriptions/{prescriptionId}`

**Validation:** `UpdatePrescriptionRequest`. Same `items` array and fields as create; each item may additionally include an optional UUID `id`, distinct within request. Existing items omitted from the submitted array are deleted; entries without an ID are new items.

**Success (200):** complete PrescriptionResource with retained/new items.

**Errors:** 401, 403, 404 prescription/item inaccessible, 409 completed consultation is read-only, 422 invalid body or item ID from another prescription. Database failures may surface as 500 for unexpected storage errors.

### Invoices

Only owner/receptionist may create invoices. There are no invoice read/update/delete routes registered. Creation accepts an appointment ID only; clinic and patient are derived from the tenant appointment, the doctor from its consultation, amount from its consultation fee, and status starts as `draft`.

#### Create invoice — `POST /api/invoices`

**Validation:** `StoreInvoiceRequest`. Body must contain only required UUID `appointment_id`; extra fields are rejected. Appointment must be in the current clinic, completed, have a consultation and same-clinic patient/doctor, and have fee greater than zero. Duplicate appointment invoice returns conflict.

**Success (201):**

```json
{"success":true,"message":"Invoice created successfully","data":{"id":"60000000-0000-4000-8000-000000000001","clinic_id":"20000000-0000-4000-8000-000000000001","invoice_number":"INV-201226-001","status":"draft","total_amount":"250.00","clinic":{"id":"20000000-0000-4000-8000-000000000001","name":"Al Shifa Clinic"},"patient":{"id":"30000000-0000-4000-8000-000000000001","name":"Ahmed Mohamed"},"doctor":{"id":"10000000-0000-4000-8000-000000000002","name":"Dr. Karim Ali","specialty":"Dentistry"},"appointment":{"id":"40000000-0000-4000-8000-000000000001","appointment_date":"2026-12-25","appointment_time":"10:30:00","status":"completed"},"items":[{"id":"70000000-0000-4000-8000-000000000001","item_type":"consultation","description":"Consultation fee","amount":"250.00"}],"created_at":"2026-12-20T10:00:00.000000Z"}}
```

**Errors:** 401, 403, 404 appointment or related same-clinic records not found, 409 appointment not completed or invoice already exists, 422 fee zero/negative or invalid/extra request fields.

## 4. Resource Reference

| Resource | Used by | Fields returned |
|---|---|---|
| `UserResource` | login, me | `id`, `clinic_id`, loaded `clinic{id,name}`, `name`, `email`, `phone`, `role`, `specialty`, `is_active` |
| `UserManagmentResource` | staff CRUD/list | `id`, `clinic_id`, loaded clinic, `name`, `username`, `email`, `phone`, `role`, `specialty`, `is_active`, timestamps |
| `PatientResource` | patient CRUD/list | `id`, `name`, `national_id`, `phone`, `clinic_id`, loaded clinic, timestamps |
| `AppointmentResource` | appointment CRUD/list | IDs, loaded clinic/patient/creator/consultation doctor, appointment date/time/fee/status, timestamps |
| `ConsultationResource` | consultation CRUD/complete | IDs, loaded clinic/patient/doctor/appointment, diagnosis, notes, completion fields, timestamps |
| `PrescriptionResource` | prescription create/show/update | IDs, loaded clinic and consultation context, loaded item resources, timestamps |
| `PrescriptionItemResource` | nested prescription items | `id`, `clinic_id`, loaded clinic, medication/dose/frequency/duration/quantity/instructions |
| `InvoiceResource` | invoice create | `id`, `clinic_id`, invoice number/status/total, loaded clinic/patient/doctor/appointment/items, created timestamp |

All relationships are serialized only when loaded. Services eager-load related rows and constrain tenant-owned relations to the current clinic. The invoice doctor is attached by `InvoiceService` from `consultations.doctor_id`; the appointment's `user_id` is exposed as creator, not misrepresented as doctor. The Resource layer performs no queries.

## 5. Enums and Fixed Values

| Field | Values in code |
|---|---|
| User role | `owner`, `doctor`, `receptionist` |
| Appointment status in schema | `pending`, `checked_in`, `in_consultation`, `completed`, `cancelled` |
| Appointment status accepted by appointment create/update requests | `pending`, `checked_in`, `in_consultation`, `cancelled`; completion is performed through consultation completion |
| Invoice status in schema | `draft`, `paid`, `locked`, `refunded`; invoice create sets `draft` |
| Prescription status | No status column or enum is defined |
| Prescription item quantity | String, e.g. `10 tablets`; not numeric in validation/schema |

## 6. Tenant Isolation and Roles

The clinic is sourced from the logged-in user's `clinic_id` by `SetTenantContext`; do not send it as a tenant selector. Patient, appointment, consultation, prescription, invoice, and staff lookups are scoped by clinic and/or the authenticated doctor as applicable. `CheckRole` blocks inactive accounts and roles not listed by each route. No route lets a frontend user select or switch tenant.

`clinic_id` appears in resource output for record context and compatibility; it is output data, not an authorization input.

## 7. Frontend Integration Guide

- Store the login token according to the frontend's security model and send it as `Authorization: Bearer <token>`; do not include it in URLs.
- On `401`, clear the token and return to login. On `403`, show access denied/account inactive; do not retry with a different clinic ID. On `422`, map `errors` by field. On `404`, treat the record as unavailable in the current tenant. On `409`, show the business conflict and refresh relevant state.
- Use UUID fields as opaque strings. IDs remain available alongside loaded summary objects; matching nested IDs equal their corresponding foreign-key fields where both are returned.
- Handle nullable values: specialty and notes may be `null`; an appointment's `doctor` can be `null` before consultation; optional clinic relations are omitted if not loaded (the current route Services load them).
- Use pagination `meta` and `links` for users and appointments. Patient list is not paginated.
- No file-upload routes or multipart request support are registered.
- No clinic creation/selection, payments, invoice retrieval, prescription status, PDF, or print endpoints are registered.

## 8. Current Gaps and Integration Notes

1. The patient migration defines `national_id` as non-null and unique. Create therefore requires a unique 14-character value; update allows omission but rejects null when supplied. The migration does not define an `address` column. Requests omit that field; it is accepted and persisted only in deployments whose patients table has the column.
2. Appointment updates support partial bodies. Any supplied date/time/fee/status must be non-null because the corresponding appointment columns are non-null. The Service blocks edits after completed status and blocks changing status to completed.
3. Prescription create/update derive each new item's tenant ID from `TenantContext`. Existing prescription items are checked against that tenant before updates/deletes; cross-clinic prescriptions and consultations are not accessible. Direct model/test-fixture creation of `PrescriptionItem` must still pass `clinic_id`, because that database column is required.
4. Errors from database FK violations on deletes and unexpected database exceptions are not converted to a stable module-specific API error envelope.
5. There is no clinic CRUD API, appointment detail for medical notes, invoice read endpoint, payment endpoint, or file upload endpoint.

## 9. Field Dictionary

`required` describes request validation. Resource fields are present whenever listed, except nullable values or relationships guarded by `whenLoaded()`. All IDs are UUID strings.

### Request fields

| Request / route | Field | Type | Required | Validation / meaning |
|---|---|---|---|---|
| Login | `email` | string | yes | Valid email |
| Login | `password` | string | yes | Credential; never returned in Resource |
| Store patient | `name` | string | yes | 3–255 characters |
| Store patient | `phone` | string | yes | Max 20 characters |
| Store patient | `national_id` | string | yes | Exactly 14 characters; unique |
| Store patient | `address` | string/null | conditional | Max 255 only if the database column exists; otherwise prohibited |
| Update patient | `name` | string | no | When sent, 3–255 characters |
| Update patient | `phone` | string/null | no | Max 20 |
| Update patient | `national_id` | string | no | When sent, required, exactly 14 characters, and unique except target patient |
| Store staff | `name`, `username`, `email`, `phone` | strings | yes | Name/username/email max 255; email valid; phone max 20; username/email/phone unique |
| Store staff | `role` | enum string | yes | `owner`, `doctor`, `receptionist` |
| Store staff | `specialty`, `syndicate_card_number` | string/null | no | Max 255; card number accepted but not returned |
| Store staff | `password` | string | yes | Min 8; stored hashed |
| Store staff | `is_active` | boolean | yes | Account active flag |
| Update staff | `name`, `username`, `email`, `phone`, `role`, `specialty`, `syndicate_card_number`, `password`, `is_active` | field-specific types above | no | Each nullable/optional; unique values ignore target user |
| Store appointment | `patient_id` | UUID | yes | Must exist in current clinic |
| Store appointment | `appointment_date` | date | yes | Today or later |
| Store appointment | `appointment_time` | string | yes | `HH:mm` |
| Store appointment | `consultation_fee` | number | yes | Min 0, max 2 decimal places |
| Store appointment | `status` | enum string | no | `pending`, `checked_in`, `in_consultation`, `cancelled` |
| Update appointment | `patient_id` | UUID | no | When sent, must exist in current clinic |
| Update appointment | `appointment_date`, `appointment_time`, `consultation_fee`, `status` | same types as store | no | Optional for partial updates; each supplied field is required/non-null; status cannot be set to `completed` through this route |
| Store consultation | `appointment_id` | UUID | yes | Must exist in current clinic |
| Store consultation | `diagnosis` | string | yes | Nonblank, max 10,000 |
| Store consultation | `notes` | string/null | no | Max 20,000 |
| Update consultation | `diagnosis` | string | no | When sent: nonblank, max 10,000 |
| Update consultation | `notes` | string/null | no | Max 20,000 |
| Store/update prescription | `items` | array | yes | 1–100 item objects |
| Prescription item | `medication_name`, `dose`, `frequency`, `duration`, `quantity` | strings | yes | Max 255 each; quantity is text, e.g. `10 tablets` |
| Prescription item | `instructions` | string/null | no | Max 10,000 |
| Update prescription item | `id` | UUID | no | Existing item ID for this prescription; distinct in request |
| Store invoice | `appointment_id` | UUID | yes | Only accepted body key; resolved within current clinic |

`clinic_id`, appointment `user_id`, consultation patient/doctor IDs, prescription ownership IDs, and invoice amount/patient/clinic fields are not accepted as ownership inputs. Some are explicitly prohibited; others are excluded from validated data or, for invoices, extra keys are rejected.

### Resource fields and sources

| Resource field(s) | Type | Source / description | Nullable or conditional |
|---|---|---|---|
| `id`, `*_id` | UUID string | Primary/foreign key from the corresponding model | Based on schema |
| `clinic_id` | UUID string | Tenant identifier retained for client context | Present on clinic-owned resources |
| `clinic` | object `{id,name}` | Loaded `clinic()` relation | Omitted when not loaded |
| `name`, `email`, `phone`, `username`, `role`, `specialty`, `is_active` | string/boolean | User columns; `is_active` serialized boolean | specialty may be null |
| `national_id` | string | Patient column; existing PatientResource output | Required by schema; create requires it and update rejects null |
| `patient` | object `{id,name}` | Loaded patient relation | Omitted when not loaded |
| `doctor` | object `{id,name,specialty}` | Consultation `doctor()` relation; invoice doctor sourced from consultation | Appointment doctor may be null; specialty may be null |
| `created_by` | object `{id,name,role}` | Appointment `user()` relation; creator, not doctor | Omitted when not loaded |
| `appointment_date` | date string | Appointment date | Present on appointment context |
| `appointment_time` | time string | Appointment time column | DB serialization may include seconds |
| `consultation_fee`, `total_amount`, `amount` | decimal string | Appointment fee, invoice total, and invoice item snapshot | Present on applicable resources |
| `status` | string | Appointment or invoice status | Values in section 5 |
| `diagnosis`, `notes` | string/null | Consultation columns on doctor-only consultation routes | notes may be null |
| `completed` | boolean | Derived from appointment status | Included when appointment relation loaded |
| `completed_at`, `created_at`, `updated_at` | ISO timestamp/null | Completion/model timestamps | completion may be null |
| `consultation` | object | Loaded prescription context: appointment ID, patient, doctor, appointment schedule/status | Omitted when not loaded; excludes diagnosis/notes |
| `items` | array | Loaded prescription item resources or invoice item summaries | Omitted when not loaded |
| `medication_name`, `dose`, `frequency`, `duration`, `quantity`, `instructions` | strings/null | Prescription item columns | instructions may be null; quantity is a string |
| `invoice_number` | string | InvoiceService sequence (`INV-DDMMYY-NNN`) | Present on invoice |
| `item_type`, `description` | strings | Invoice item snapshot | Present on invoice items |

For paginated endpoints, each item in top-level `data` is the corresponding complete Resource object. Pagination metadata is generated by Laravel and is not part of a domain Resource.

## 10. Success Response Examples for Every Route

The following closes the per-route response reference: routes sharing one Resource return the same complete `data` shape, with the changed values reflected after an update. `GET`/`POST`/`PUT`/`PATCH` wrappers retain their own message and status from the endpoint sections above.

| Route(s) | Complete `data` payload |
|---|---|
| `GET /api/auth/me` | Complete `UserResource` object shown under **Current user**. |
| `POST /api/patients` | Complete `PatientResource` object shown as the `data` array item under **List patients**. |
| `GET /api/patients/{patientId}` | Same complete single `PatientResource` object as create; `data` is an object, not an array. |
| `PUT /api/patients/{patientId}` | Same complete single `PatientResource`; updated fields reflect saved values. |
| `GET /api/users/{userId}` | Complete `UserManagmentResource` object shown as the `data` item under **List staff**. |
| `POST /api/users` | Same complete single `UserManagmentResource` object; status is 201. |
| `PUT /api/users/{userId}` | Same complete single `UserManagmentResource`; updated fields reflect saved values. |
| `GET /api/appointments/{appointmentId}` | Complete `AppointmentResource` object shown as the `data` item under **List appointments**. |
| `POST /api/appointments` | Same complete single `AppointmentResource`; `doctor` is `null` unless consultation/doctor is loaded; status is 201. |
| `PUT /api/appointments/{appointmentId}` | Same complete single `AppointmentResource`; updated fields reflect saved values. |
| `POST /api/consultations` | Complete `ConsultationResource` shown under **Create consultation**. |
| `GET /api/consultations/{consultationId}` | Same complete single `ConsultationResource` shape as create. |
| `PATCH /api/consultations/{consultationId}` | Same complete `ConsultationResource`; diagnosis/notes reflect saved values. |
| `POST /api/consultations/{consultationId}/complete` | Same complete `ConsultationResource`; `completed` is true and appointment status is `completed`. |
| `POST /api/consultations/{consultationId}/prescription` | Complete `PrescriptionResource` described under **Prescriptions**, with new item IDs and the submitted medication values. |
| `GET /api/consultations/{consultationId}/prescription` | Same complete `PrescriptionResource`, with persisted items. |
| `PATCH /api/prescriptions/{prescriptionId}` | Same complete `PrescriptionResource`, with the retained/new persisted items. |
| `POST /api/invoices` | Complete `InvoiceResource` shown under **Create invoice**. |

Delete routes return `data:null` as shown in their endpoint details. `POST /api/auth/login` and `POST /api/auth/logout` also have their complete response envelopes shown in Authentication. The two paginated list routes include the complete Resource example plus their top-level `meta`/`links` shape in their module sections.
