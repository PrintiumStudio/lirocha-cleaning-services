import type {ModuleId} from '../navigation';
import type {Role} from '../contracts';
export type FieldSpec={key:string;label:string;kind:'int'|'decimal'|'text'|'email'|'date'|'choice'|'ids'|'legs';min?:number;max?:number;initial?:string;nullable?:boolean;optional?:boolean;options?:readonly string[];numeric?:boolean;pattern?:string};
export type Operation={id:string;module:ModuleId;label:string;method:'GET'|'POST';path:string;roles:readonly Role[];fields:readonly FieldSpec[];required:readonly string[];show:readonly string[];columns?:readonly string[];page?:'offset'|'cursor'|'revision';write?:boolean;fixed?:Readonly<Record<string,unknown>>};
export const operations:readonly Operation[]=Object.freeze([
  {
    "id": "crm.leads",
    "module": "crm",
    "label": "Leads",
    "method": "GET",
    "path": "leads",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "name",
      "email",
      "city",
      "service",
      "status",
      "client_id"
    ],
    "page": "offset"
  },
  {
    "id": "crm.lead",
    "module": "crm",
    "label": "Lead details",
    "method": "GET",
    "path": "leads/{id}",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "name",
      "email",
      "phone",
      "city",
      "service",
      "status",
      "client_id",
      "message",
      "created_at"
    ]
  },
  {
    "id": "crm.clients",
    "module": "crm",
    "label": "Clients",
    "method": "GET",
    "path": "admin/clients",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "name",
      "email",
      "phone",
      "created_at"
    ],
    "page": "offset"
  },
  {
    "id": "crm.clients-detail",
    "module": "crm",
    "label": "Clients details",
    "method": "GET",
    "path": "admin/clients/{id}",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "name",
      "email",
      "phone",
      "created_at"
    ]
  },
  {
    "id": "crm.estimates",
    "module": "crm",
    "label": "Estimates",
    "method": "GET",
    "path": "admin/estimates",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "lead_id",
      "client_id",
      "service",
      "city",
      "frequency",
      "total_cents",
      "status"
    ],
    "page": "offset"
  },
  {
    "id": "crm.estimates-detail",
    "module": "crm",
    "label": "Estimates details",
    "method": "GET",
    "path": "admin/estimates/{id}",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "lead_id",
      "client_id",
      "service",
      "city",
      "frequency",
      "total_cents",
      "status"
    ]
  },
  {
    "id": "crm.jobs",
    "module": "crm",
    "label": "Jobs",
    "method": "GET",
    "path": "admin/jobs",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "client_id",
      "estimate_id",
      "status",
      "created_at"
    ],
    "page": "offset"
  },
  {
    "id": "crm.jobs-detail",
    "module": "crm",
    "label": "Jobs details",
    "method": "GET",
    "path": "admin/jobs/{id}",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "client_id",
      "estimate_id",
      "status",
      "created_at"
    ]
  },
  {
    "id": "crm.schedules",
    "module": "crm",
    "label": "Schedule",
    "method": "GET",
    "path": "admin/schedules",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "job_id",
      "starts_at",
      "ends_at",
      "timezone"
    ],
    "page": "offset"
  },
  {
    "id": "crm.create",
    "module": "crm",
    "label": "Create lead",
    "method": "POST",
    "path": "leads",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "name",
        "label": "Customer name",
        "kind": "text",
        "max": 120
      },
      {
        "key": "email",
        "label": "Email",
        "kind": "email",
        "max": 254
      },
      {
        "key": "phone",
        "label": "Phone",
        "kind": "text",
        "max": 40
      },
      {
        "key": "city",
        "label": "City",
        "kind": "choice",
        "options": [
          "Manchester",
          "Bedford",
          "Goffstown",
          "Hooksett",
          "Auburn",
          "Derry",
          "Nashua",
          "Salem",
          "Other"
        ],
        "initial": "Manchester"
      },
      {
        "key": "service",
        "label": "Service",
        "kind": "choice",
        "options": [
          "Residential Cleaning",
          "Deep Cleaning",
          "Move In / Move Out",
          "Commercial Cleaning"
        ],
        "initial": "Residential Cleaning"
      },
      {
        "key": "message",
        "label": "Message",
        "kind": "text",
        "max": 3000,
        "initial": "",
        "optional": true
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id"
    ],
    "write": true
  },
  {
    "id": "crm.transition",
    "module": "crm",
    "label": "Change lead status",
    "method": "POST",
    "path": "admin/leads/{id}/transition",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Lead ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_status",
        "label": "Current status",
        "kind": "choice",
        "options": [
          "new",
          "contacted"
        ],
        "initial": "new"
      },
      {
        "key": "status",
        "label": "New status",
        "kind": "choice",
        "options": [
          "contacted",
          "closed"
        ],
        "initial": "contacted"
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "status"
    ],
    "write": true
  },
  {
    "id": "crm.convert",
    "module": "crm",
    "label": "Convert lead to client",
    "method": "POST",
    "path": "admin/leads/{id}/convert",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Lead ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "client_id",
      "status"
    ],
    "show": [
      "id",
      "client_id",
      "status"
    ],
    "write": true,
    "fixed": {
      "expected_status": "contacted"
    }
  },
  {
    "id": "home-dna.list",
    "module": "home-dna",
    "label": "Properties by client",
    "method": "POST",
    "path": "admin/home-dna/list",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "client_id",
        "label": "Client ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "label",
      "revision",
      "updated_at"
    ],
    "page": "cursor"
  },
  {
    "id": "home-dna.get",
    "module": "home-dna",
    "label": "Property details",
    "method": "POST",
    "path": "admin/home-dna/get",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "profile",
      "revision"
    ],
    "show": [
      "id",
      "client_id",
      "revision",
      "profile",
      "created_at",
      "updated_at"
    ]
  },
  {
    "id": "home-dna.history",
    "module": "home-dna",
    "label": "Revision history",
    "method": "POST",
    "path": "admin/home-dna/history",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "before_revision",
        "label": "Before revision",
        "kind": "int",
        "min": 1,
        "max": 1000001,
        "initial": "1000001"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "10"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "revision",
      "created_at",
      "profile"
    ],
    "page": "revision"
  },
  {
    "id": "quote.policy",
    "module": "quote",
    "label": "Pricing policy",
    "method": "POST",
    "path": "admin/smart-quote/policy",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "policy"
    ],
    "show": [
      "policy"
    ]
  },
  {
    "id": "quote.calculate",
    "module": "quote",
    "label": "Calculate quote (preview)",
    "method": "POST",
    "path": "admin/smart-quote/calculate",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "property_id",
        "label": "Property ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "property_revision",
        "label": "Property revision",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "policy_version",
        "label": "Policy version",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "service",
        "label": "Service",
        "kind": "choice",
        "options": [
          "residential",
          "deep",
          "move",
          "commercial"
        ],
        "initial": "residential"
      },
      {
        "key": "frequency",
        "label": "Frequency",
        "kind": "choice",
        "options": [
          "onetime",
          "monthly",
          "biweekly",
          "weekly"
        ],
        "initial": "onetime"
      },
      {
        "key": "city",
        "label": "City",
        "kind": "choice",
        "options": [
          "Manchester",
          "Bedford",
          "Goffstown",
          "Hooksett",
          "Auburn",
          "Derry",
          "Nashua",
          "Salem",
          "Other"
        ],
        "initial": "Manchester"
      },
      {
        "key": "crew",
        "label": "Crew size",
        "kind": "int",
        "min": 1,
        "max": 12,
        "initial": "1"
      },
      {
        "key": "travel_minutes",
        "label": "Travel minutes",
        "kind": "int",
        "min": 0,
        "max": 480,
        "initial": "0"
      },
      {
        "key": "distance_hundredths",
        "label": "Distance (hundredths of a mile)",
        "kind": "int",
        "min": 0,
        "max": 100000,
        "initial": "0"
      },
      {
        "key": "extras.oven",
        "label": "oven",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.refrigerator",
        "label": "refrigerator",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.interior_windows",
        "label": "interior windows",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.inside_cabinets",
        "label": "inside cabinets",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.bed_linen",
        "label": "bed linen",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.baseboards",
        "label": "baseboards",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "proposed_cents",
        "label": "Proposed price (USD cents)",
        "kind": "int",
        "min": 0,
        "max": 2000000000,
        "nullable": true
      }
    ],
    "required": [
      "result",
      "property_revision",
      "policy_version"
    ],
    "show": [
      "property_revision",
      "policy_version",
      "result"
    ]
  },
  {
    "id": "quote.list",
    "module": "quote",
    "label": "Saved proposals",
    "method": "POST",
    "path": "admin/smart-quote/list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "property_id",
        "label": "Property ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "property_id",
      "property_revision",
      "proposed_price_cents",
      "decision",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "quote.get",
    "module": "quote",
    "label": "Quote details",
    "method": "POST",
    "path": "admin/smart-quote/get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "result"
    ],
    "show": [
      "id",
      "property_id",
      "property_revision",
      "policy_version",
      "decision",
      "inputs",
      "result"
    ]
  },
  {
    "id": "booking.capacity",
    "module": "booking",
    "label": "Team capacity",
    "method": "POST",
    "path": "admin/smart-booking/capacity",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "team_id",
        "label": "Team ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "capacity"
    ],
    "show": [
      "capacity"
    ]
  },
  {
    "id": "booking.preview",
    "module": "booking",
    "label": "Plan booking (manual travel preview)",
    "method": "POST",
    "path": "admin/smart-booking/preview",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "quote_id",
        "label": "Quote ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "start_date",
        "label": "Start date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "start_minute",
        "label": "Start minute after midnight",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "540"
      },
      {
        "key": "count",
        "label": "Occurrences",
        "kind": "int",
        "min": 1,
        "max": 12,
        "initial": "1"
      },
      {
        "key": "team_ids",
        "label": "Candidate team IDs (comma separated)",
        "kind": "ids"
      },
      {
        "key": "state",
        "label": "State code",
        "kind": "text",
        "max": 2,
        "initial": "NH"
      },
      {
        "key": "locality_key",
        "label": "Locality key",
        "kind": "text",
        "max": 80
      },
      {
        "key": "area_revision",
        "label": "Coverage revision",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "route.destination_lat",
        "label": "Destination latitude",
        "kind": "decimal",
        "min": -90,
        "max": 90,
        "nullable": false
      },
      {
        "key": "route.destination_lon",
        "label": "Destination longitude",
        "kind": "decimal",
        "min": -180,
        "max": 180,
        "nullable": false
      },
      {
        "key": "route.out_minutes",
        "label": "Outbound minutes",
        "kind": "int",
        "min": 0,
        "max": 360,
        "initial": "0"
      },
      {
        "key": "route.in_minutes",
        "label": "Return minutes",
        "kind": "int",
        "min": 0,
        "max": 360,
        "initial": "0"
      },
      {
        "key": "route.out_tenths",
        "label": "Outbound tenths of a mile",
        "kind": "int",
        "min": 0,
        "max": 3000,
        "initial": "0"
      },
      {
        "key": "route.in_tenths",
        "label": "Return tenths of a mile",
        "kind": "int",
        "min": 0,
        "max": 3000,
        "initial": "0"
      },
      {
        "key": "replace_id",
        "label": "Existing proposal ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "options",
      "rejected",
      "booking_authorized"
    ],
    "show": [
      "quote_id",
      "route",
      "price_cents",
      "margin_bps",
      "options",
      "rejected",
      "booking_authorized",
      "traffic_live"
    ],
    "fixed": {
      "route.mode": "manual"
    }
  },
  {
    "id": "booking.list",
    "module": "booking",
    "label": "Saved booking proposals",
    "method": "POST",
    "path": "admin/smart-booking/list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "team_id",
      "status",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "booking.get",
    "module": "booking",
    "label": "Booking proposal details",
    "method": "POST",
    "path": "admin/smart-booking/get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "status",
      "snapshot"
    ],
    "show": [
      "id",
      "status",
      "reason",
      "snapshot",
      "supersedes"
    ]
  },
  {
    "id": "logistics.context",
    "module": "logistics",
    "label": "Load route context",
    "method": "POST",
    "path": "admin/logistics/context",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "job_id",
        "label": "Pending job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "start_date",
        "label": "Start date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "days",
        "label": "Days",
        "kind": "int",
        "min": 1,
        "max": 7,
        "initial": "1"
      }
    ],
    "required": [
      "candidate",
      "days",
      "required_legs",
      "context_revision"
    ],
    "show": [
      "candidate",
      "days",
      "required_legs",
      "context_revision",
      "timezone",
      "coverage_policy",
      "road_routing_available"
    ]
  },
  {
    "id": "logistics.recommend",
    "module": "logistics",
    "label": "Recommend route (manual travel preview)",
    "method": "POST",
    "path": "admin/logistics/recommend",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "job_id",
        "label": "Pending job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "start_date",
        "label": "Start date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "days",
        "label": "Days",
        "kind": "int",
        "min": 1,
        "max": 7,
        "initial": "1"
      },
      {
        "key": "context_revision",
        "label": "Context revision (SHA256)",
        "kind": "text",
        "max": 64,
        "pattern": "^[a-f0-9]{64}$"
      },
      {
        "key": "planning.state",
        "label": "State",
        "kind": "text",
        "max": 2,
        "initial": "NH"
      },
      {
        "key": "planning.work_start",
        "label": "Work start (minute)",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "480"
      },
      {
        "key": "planning.work_end",
        "label": "Work end (minute)",
        "kind": "int",
        "min": 1,
        "max": 1440,
        "initial": "1020"
      },
      {
        "key": "planning.lunch_start",
        "label": "Lunch start (minute)",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "720"
      },
      {
        "key": "planning.lunch_end",
        "label": "Lunch end (minute)",
        "kind": "int",
        "min": 1,
        "max": 1440,
        "initial": "750"
      },
      {
        "key": "planning.buffer_minutes",
        "label": "Buffer minutes",
        "kind": "int",
        "min": 0,
        "max": 60,
        "initial": "15"
      },
      {
        "key": "planning.cost_cents_per_mile",
        "label": "Cost (USD cents per mile)",
        "kind": "int",
        "min": 0,
        "max": 1000,
        "initial": "65"
      },
      {
        "key": "planning.legs",
        "label": "Travel legs: from,to,minutes,tenths-mile; separate with semicolon (HQ or job ID)",
        "kind": "legs"
      },
      {
        "key": "planning.locality_key",
        "label": "Locality key (optional)",
        "kind": "text",
        "max": 80,
        "nullable": true
      },
      {
        "key": "planning.destination_lat",
        "label": "Destination latitude (optional)",
        "kind": "decimal",
        "min": -90,
        "max": 90,
        "nullable": true
      },
      {
        "key": "planning.destination_lon",
        "label": "Destination longitude (optional)",
        "kind": "decimal",
        "min": -180,
        "max": 180,
        "nullable": true
      }
    ],
    "required": [
      "recommendations",
      "excluded_days",
      "context_revision"
    ],
    "show": [
      "mode",
      "service_area",
      "recommendations",
      "excluded_days",
      "context_revision",
      "schedule_modified",
      "traffic_live"
    ]
  },
  {
    "id": "coverage.states",
    "module": "coverage",
    "label": "States and census catalog",
    "method": "POST",
    "path": "admin/service-areas/states",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [],
    "required": [
      "items",
      "imports"
    ],
    "show": [
      "items",
      "imports"
    ],
    "columns": [
      "code",
      "name"
    ]
  },
  {
    "id": "coverage.get",
    "module": "coverage",
    "label": "Coverage policy",
    "method": "POST",
    "path": "admin/service-areas/get",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [],
    "required": [
      "policy"
    ],
    "show": [
      "policy"
    ]
  },
  {
    "id": "coverage.search",
    "module": "coverage",
    "label": "Find localities",
    "method": "POST",
    "path": "admin/service-areas/search",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "state",
        "label": "State",
        "kind": "text",
        "max": 2,
        "initial": "NH"
      },
      {
        "key": "prefix",
        "label": "Locality prefix",
        "kind": "text",
        "max": 80,
        "initial": "Manchester"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "name",
      "state",
      "kind",
      "key",
      "vintage"
    ]
  },
  {
    "id": "coverage.evaluate",
    "module": "coverage",
    "label": "Evaluate coverage (manual evidence)",
    "method": "POST",
    "path": "admin/service-areas/evaluate",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "state",
        "label": "State",
        "kind": "text",
        "max": 2,
        "initial": "NH"
      },
      {
        "key": "locality_key",
        "label": "Locality key",
        "kind": "text",
        "max": 80,
        "nullable": true
      },
      {
        "key": "team_id",
        "label": "Team ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      },
      {
        "key": "destination_lat",
        "label": "Latitude",
        "kind": "decimal",
        "min": -90,
        "max": 90,
        "nullable": true
      },
      {
        "key": "destination_lon",
        "label": "Longitude",
        "kind": "decimal",
        "min": -180,
        "max": 180,
        "nullable": true
      },
      {
        "key": "road_out_miles",
        "label": "Outbound road miles",
        "kind": "decimal",
        "min": 0,
        "max": 500,
        "nullable": true
      },
      {
        "key": "road_in_miles",
        "label": "Return road miles",
        "kind": "decimal",
        "min": 0,
        "max": 500,
        "nullable": true
      },
      {
        "key": "out_minutes",
        "label": "Outbound minutes",
        "kind": "int",
        "min": 0,
        "max": 720,
        "nullable": true
      },
      {
        "key": "in_minutes",
        "label": "Return minutes",
        "kind": "int",
        "min": 0,
        "max": 720,
        "nullable": true
      }
    ],
    "required": [
      "decision",
      "booking_authorized"
    ],
    "show": [
      "decision",
      "air_miles",
      "verified",
      "booking_authorized"
    ]
  },
  {
    "id": "tracking.owner",
    "module": "tracking",
    "label": "Tracking status",
    "method": "POST",
    "path": "tracking/owner",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "job_id",
        "label": "Job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "job_id",
      "status",
      "position"
    ],
    "show": [
      "job_id",
      "status",
      "position",
      "straight_line_m",
      "approaching",
      "updated_at",
      "eta",
      "eta_minutes",
      "eta_source",
      "traffic_live"
    ]
  },
  {
    "id": "quality.list",
    "module": "quality",
    "label": "Inspections",
    "method": "POST",
    "path": "admin/quality/list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "job_id",
      "property_id",
      "phase",
      "round",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "quality.get",
    "module": "quality",
    "label": "Inspection details",
    "method": "POST",
    "path": "admin/quality/get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "inspection_id",
        "label": "Inspection ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "phase",
      "summary"
    ],
    "show": [
      "id",
      "job_id",
      "property_id",
      "phase",
      "round",
      "summary",
      "items",
      "checklist",
      "corrections",
      "photo_consent"
    ]
  },
  {
    "id": "quality.metrics",
    "module": "quality",
    "label": "Quality indicators",
    "method": "POST",
    "path": "admin/quality/metrics",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "days",
        "label": "Period (days)",
        "kind": "choice",
        "options": [
          "30",
          "90"
        ],
        "initial": "30",
        "numeric": true
      }
    ],
    "required": [
      "inspections",
      "finalized",
      "partial"
    ],
    "show": [
      "days",
      "inspections",
      "finalized",
      "average_score",
      "completion_percent",
      "rework_percent",
      "average_rating",
      "rating_count",
      "open_corrections",
      "overdue_corrections",
      "recurring_property_categories",
      "partial",
      "targets",
      "disciplinary_authorized"
    ]
  },
  {
    "id": "finance.list",
    "module": "finance",
    "label": "Financial records",
    "method": "POST",
    "path": "admin/finance/list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "kind",
        "label": "Record type",
        "kind": "choice",
        "options": [
          "invoice",
          "bill",
          "entries"
        ],
        "initial": "invoice"
      },
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "kind",
      "status",
      "amount_cents",
      "outstanding_cents",
      "issued_on",
      "due_on",
      "effective_on",
      "debit",
      "credit"
    ],
    "page": "cursor"
  },
  {
    "id": "finance.get",
    "module": "finance",
    "label": "Financial document",
    "method": "POST",
    "path": "admin/finance/get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "document_id",
        "label": "Document ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "kind",
      "status"
    ],
    "show": [
      "id",
      "kind",
      "status",
      "amount_cents",
      "outstanding_cents",
      "issued_on",
      "due_on",
      "entries"
    ]
  },
  {
    "id": "finance.report",
    "module": "finance",
    "label": "Financial report",
    "method": "POST",
    "path": "admin/finance/report",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "from",
        "label": "From date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "through",
        "label": "Through date",
        "kind": "date",
        "initial": "@today"
      }
    ],
    "required": [
      "currency",
      "pnl",
      "cash_flow",
      "balance"
    ],
    "show": [
      "currency",
      "synthetic",
      "from",
      "through",
      "balance",
      "pnl",
      "cash_flow",
      "overdue_receivable_cents",
      "overdue_payable_cents",
      "reconciliation",
      "alerts",
      "accounting_certified"
    ]
  },
  {
    "id": "governance.team",
    "module": "governance",
    "label": "Team directory",
    "method": "GET",
    "path": "admin/governance/team",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "display_name",
      "work_role",
      "active",
      "created_at"
    ],
    "page": "offset"
  },
  {
    "id": "governance.assignments",
    "module": "governance",
    "label": "Assignments",
    "method": "GET",
    "path": "admin/governance/assignments",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "job_id",
      "team_id",
      "created_at"
    ],
    "page": "offset"
  },
  {
    "id": "governance.billing-summary",
    "module": "governance",
    "label": "Internal billing summary",
    "method": "GET",
    "path": "admin/governance/billing-summary",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "currency",
      "statuses"
    ],
    "show": [
      "currency",
      "statuses"
    ]
  },
  {
    "id": "governance.team-create",
    "module": "governance",
    "label": "Create team member",
    "method": "POST",
    "path": "admin/governance/team",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "display_name",
        "label": "Display name",
        "kind": "text",
        "max": 120
      },
      {
        "key": "work_role",
        "label": "Work role",
        "kind": "text",
        "max": 80
      }
    ],
    "required": [
      "id",
      "active"
    ],
    "show": [
      "id",
      "active"
    ],
    "write": true
  },
  {
    "id": "inventory.list",
    "module": "inventory",
    "label": "Inventory records",
    "method": "POST",
    "path": "admin/inventory/list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "kind",
        "label": "Record type",
        "kind": "choice",
        "options": [
          "products",
          "locations",
          "suppliers",
          "orders",
          "order_events",
          "lots",
          "requests",
          "request_events",
          "moves"
        ],
        "initial": "products"
      },
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "sku",
      "label",
      "code",
      "kind",
      "category",
      "status",
      "product_id",
      "location_id",
      "quantity",
      "received_qty",
      "remaining_qty",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "inventory.report",
    "module": "inventory",
    "label": "Stock and supply report",
    "method": "POST",
    "path": "admin/inventory/report",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "low_stock_count",
      "pending_requests",
      "open_orders_count"
    ],
    "show": [
      "low_stock_count",
      "pending_requests",
      "open_orders_count",
      "inventory_value_cents",
      "expired_value_cents",
      "products",
      "stock",
      "alerts",
      "recommendations"
    ]
  },
  {
    "id": "academy.report",
    "module": "academy",
    "label": "Training and certifications",
    "method": "POST",
    "path": "admin/academy/report",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "metrics",
      "courses",
      "enrollments"
    ],
    "show": [
      "metrics",
      "courses",
      "versions",
      "paths",
      "enrollments",
      "skills_matrix",
      "alerts",
      "recommendations",
      "internal_only",
      "employment_decisions_authorized"
    ]
  },
  {
    "id": "academy.get",
    "module": "academy",
    "label": "Enrollment details",
    "method": "POST",
    "path": "admin/academy/get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "enrollment_id",
        "label": "Enrollment ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "team_id",
      "skill",
      "status",
      "progress_percent",
      "attempts",
      "certificate",
      "overdue"
    ]
  },
  {
    "id": "academy.curriculum",
    "module": "academy",
    "label": "Course curriculum",
    "method": "POST",
    "path": "admin/academy/curriculum",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "version_id",
        "label": "Course version ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "course_id",
      "version",
      "lessons",
      "questions",
      "passing_score",
      "validity_days",
      "practical_required"
    ]
  },
  {
    "id": "academy.verify",
    "module": "academy",
    "label": "Verify internal certificate",
    "method": "POST",
    "path": "admin/academy/verify",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "code",
        "label": "Certificate code",
        "kind": "text",
        "max": 32,
        "pattern": "^SYN-LRA-[A-F0-9]{24}$"
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "code",
      "status",
      "issued_at",
      "expires_at",
      "days_remaining",
      "expires_on"
    ]
  },
  {
    "id": "airbnb.dashboard",
    "module": "airbnb",
    "label": "Stay calendar",
    "method": "POST",
    "path": "admin/airbnb/dashboard",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "from",
        "label": "From date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "through",
        "label": "Through date",
        "kind": "date",
        "initial": "@today"
      }
    ],
    "required": [
      "properties",
      "items"
    ],
    "show": [
      "from",
      "through",
      "properties",
      "items",
      "external_sync",
      "partial",
      "timezone"
    ],
    "columns": [
      "id",
      "rental_id",
      "channel",
      "status",
      "arrival_at",
      "departure_at",
      "same_day"
    ]
  },
  {
    "id": "airbnb.profile-list",
    "module": "airbnb",
    "label": "Rental properties",
    "method": "POST",
    "path": "admin/airbnb/profile-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "property_id",
      "version",
      "home_current",
      "cleaning_minutes"
    ],
    "page": "cursor"
  },
  {
    "id": "airbnb.profile-get",
    "module": "airbnb",
    "label": "Rental profile",
    "method": "POST",
    "path": "admin/airbnb/profile-get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "property_id"
    ],
    "show": [
      "id",
      "property_id",
      "version",
      "home_current",
      "checkin_minute",
      "checkout_minute",
      "cleaning_minutes",
      "buffer_minutes",
      "linen_required"
    ]
  },
  {
    "id": "airbnb.stay-list",
    "module": "airbnb",
    "label": "Stays",
    "method": "POST",
    "path": "admin/airbnb/stay-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      },
      {
        "key": "rental_id",
        "label": "Rental ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "rental_id",
      "channel",
      "status",
      "arrival_at",
      "departure_at",
      "version"
    ],
    "page": "cursor"
  },
  {
    "id": "airbnb.stay-get",
    "module": "airbnb",
    "label": "Stay details",
    "method": "POST",
    "path": "admin/airbnb/stay-get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "rental_id",
      "status"
    ],
    "show": [
      "id",
      "rental_id",
      "channel",
      "status",
      "arrival_at",
      "departure_at",
      "arrival_local",
      "departure_local",
      "version"
    ]
  },
  {
    "id": "airbnb.turnover-list",
    "module": "airbnb",
    "label": "Turnovers",
    "method": "POST",
    "path": "admin/airbnb/turnover-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      },
      {
        "key": "rental_id",
        "label": "Rental ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "rental_id",
      "stay_id",
      "status",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "airbnb.turnover-get",
    "module": "airbnb",
    "label": "Turnover readiness",
    "method": "POST",
    "path": "admin/airbnb/turnover-get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Record ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "status",
      "planning",
      "readiness",
      "linen",
      "events",
      "finance",
      "logistics",
      "state",
      "ready",
      "late",
      "guest_notified"
    ],
    "fixed": {
      "finance_from": null,
      "finance_through": null,
      "logistics": null
    }
  },
  {
    "id": "airbnb.turnover-preview",
    "module": "airbnb",
    "label": "Turnover preview",
    "method": "POST",
    "path": "admin/airbnb/turnover-preview",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "stay_id",
        "label": "Stay ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "quote_id",
        "label": "Quote ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      },
      {
        "key": "manual_deadline",
        "label": "Manual deadline (UTC ISO, optional)",
        "kind": "text",
        "max": 25,
        "nullable": true,
        "pattern": "^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$"
      }
    ],
    "required": [
      "planning",
      "dry_run"
    ],
    "show": [
      "planning",
      "dry_run",
      "reviewed_at"
    ],
    "fixed": {
      "booking": null
    }
  },
  {
    "id": "enterprise.dashboard",
    "module": "enterprise",
    "label": "Enterprise performance",
    "method": "POST",
    "path": "admin/enterprise/dashboard",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "from",
        "label": "From date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "through",
        "label": "Through date",
        "kind": "date",
        "initial": "@today"
      }
    ],
    "required": [
      "tickets",
      "renewal_review",
      "service_performance"
    ],
    "show": [
      "from",
      "through",
      "tickets",
      "renewal_review",
      "service_performance",
      "external_notifications"
    ]
  },
  {
    "id": "enterprise.account-list",
    "module": "enterprise",
    "label": "Enterprise accounts",
    "method": "POST",
    "path": "admin/enterprise/account-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "client_id",
      "name",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "enterprise.site-list",
    "module": "enterprise",
    "label": "Service sites",
    "method": "POST",
    "path": "admin/enterprise/site-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      },
      {
        "key": "account_id",
        "label": "Account ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "account_id",
      "property_id",
      "label",
      "version",
      "status"
    ],
    "page": "cursor"
  },
  {
    "id": "enterprise.contract-list",
    "module": "enterprise",
    "label": "Contracts",
    "method": "POST",
    "path": "admin/enterprise/contract-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      },
      {
        "key": "account_id",
        "label": "Account ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "account_id",
      "version",
      "status",
      "starts_on",
      "ends_on"
    ],
    "page": "cursor"
  },
  {
    "id": "enterprise.ticket-list",
    "module": "enterprise",
    "label": "Service tickets",
    "method": "POST",
    "path": "admin/enterprise/ticket-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      },
      {
        "key": "site_id",
        "label": "Site ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "site_id",
      "kind",
      "status",
      "priority",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "automation.catalog",
    "module": "automation",
    "label": "Skill catalog",
    "method": "POST",
    "path": "admin/automation/catalog",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "skills",
      "scheduler_enabled"
    ],
    "show": [
      "skills",
      "scheduler_enabled",
      "worktrunk",
      "rule_metrics"
    ]
  },
  {
    "id": "automation.rule-list",
    "module": "automation",
    "label": "Automation rules",
    "method": "POST",
    "path": "admin/automation/rule-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "name",
      "version",
      "enabled",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "automation.run-list",
    "module": "automation",
    "label": "Execution review history",
    "method": "POST",
    "path": "admin/automation/run-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "skill",
      "status",
      "state",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "automation.run-get",
    "module": "automation",
    "label": "Run details",
    "method": "POST",
    "path": "admin/automation/run-get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "run_id",
        "label": "Run ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "skill",
      "state",
      "status",
      "summary",
      "events",
      "created_at"
    ]
  },
  {
    "id": "automation.preview",
    "module": "automation",
    "label": "Simulate business skill",
    "method": "POST",
    "path": "admin/automation/preview",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "skill",
        "label": "Read-only skill",
        "kind": "choice",
        "options": [
          "inventory-manager",
          "academy-coach"
        ],
        "initial": "inventory-manager"
      }
    ],
    "required": [
      "skill",
      "summary",
      "dry_run"
    ],
    "show": [
      "skill",
      "summary",
      "dry_run"
    ],
    "fixed": {
      "params": {}
    }
  },
  {
    "id": "smart-ai.catalog",
    "module": "smart-ai",
    "label": "Intelligence catalog",
    "method": "POST",
    "path": "admin/smart-ai/catalog",
    "roles": [
      "owner"
    ],
    "fields": [],
    "required": [
      "intents",
      "profiles",
      "engine"
    ],
    "show": [
      "profiles",
      "intents",
      "engine",
      "generative_model",
      "autonomous_execution",
      "policy"
    ]
  },
  {
    "id": "smart-ai.run-list",
    "module": "smart-ai",
    "label": "Review history",
    "method": "POST",
    "path": "admin/smart-ai/run-list",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "after_id",
        "label": "After record ID",
        "kind": "int",
        "min": 0,
        "max": 9007199254740991,
        "initial": "0"
      },
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 25,
        "initial": "25"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "columns": [
      "id",
      "intent",
      "state",
      "created_at"
    ],
    "page": "cursor"
  },
  {
    "id": "smart-ai.run-get",
    "module": "smart-ai",
    "label": "Review details",
    "method": "POST",
    "path": "admin/smart-ai/run-get",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "run_id",
        "label": "Run ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id",
      "intent",
      "state",
      "recommendation",
      "evidence",
      "feedback",
      "created_at"
    ]
  },
  {
    "id": "smart-ai.dashboard",
    "module": "smart-ai",
    "label": "Intelligence activity",
    "method": "POST",
    "path": "admin/smart-ai/dashboard",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "from",
        "label": "From date",
        "kind": "date",
        "initial": "@today"
      },
      {
        "key": "through",
        "label": "Through date",
        "kind": "date",
        "initial": "@today"
      }
    ],
    "required": [
      "run_counts",
      "policy"
    ],
    "show": [
      "from",
      "through",
      "run_counts",
      "policy",
      "autonomous_execution",
      "learning_enabled"
    ]
  },
  {
    "id": "smart-ai.preview",
    "module": "smart-ai",
    "label": "Preview recommendation",
    "method": "POST",
    "path": "admin/smart-ai/preview",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "intent",
        "label": "Read-only intent",
        "kind": "choice",
        "options": [
          "crm-overview",
          "coverage-status",
          "inventory-manager",
          "academy-coach",
          "governance-status"
        ],
        "initial": "crm-overview"
      }
    ],
    "required": [
      "recommendation"
    ],
    "show": [
      "intent",
      "recommendation",
      "evidence",
      "policy_version",
      "dry_run",
      "sources",
      "commercial_action_authorized"
    ],
    "fixed": {
      "params": {}
    }
  }
]);
export function operation(id:string):Operation{const op=operations.find(x=>x.id===id);if(!op)throw Error('Unknown operation');return op;}
