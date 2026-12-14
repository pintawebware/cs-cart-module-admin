define({ "api": [
  {
    "type": "post",
    "url": "getcategories",
    "title": "Get Categories",
    "version": "2.0.0",
    "name": "getcategories",
    "group": "Category",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "array",
            "optional": false,
            "field": "Category",
            "description": "<p>list.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "status",
            "description": "<p>true.</p> <p>HTTP/1.1 200 OK { &quot;response&quot;: { &quot;id&quot;: &quot;165&quot;, &quot;name&quot;: &quot;Планшеты&quot;, &quot;parent&quot;: false }, { &quot;id&quot;: &quot;166&quot;, &quot;name&quot;: &quot;Электроника&quot;, &quot;parent&quot;: true }, &quot;status&quot;: true, &quot;version&quot;: 2.0 }</p>"
          }
        ]
      }
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Category list is empty\",\n  \"version\": 2.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Category"
  },
  {
    "type": "post",
    "url": "changeorderdelivery",
    "title": "Change Order Delivery",
    "version": "1.0.0",
    "name": "changeorderdelivery",
    "group": "Change",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>unique order ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "address",
            "description": "<p>New shipping address.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "city",
            "description": "<p>New shipping city.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "response",
            "description": "<p>Status of change address.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n      \"status\": true,\n      \"version\": 1.0\n }",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\": \"Can not change address\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Change"
  },
  {
    "type": "post",
    "url": "changestatus",
    "title": "Change Status",
    "version": "1.0.0",
    "name": "changestatus",
    "group": "Change",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>unique order ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "status_id",
            "description": "<p>unique status ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>Name of the new status.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "date_added",
            "description": "<p>Date of adding status.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n       \"response\":\n           {\n               \"name\" : \"Выполнен\",\n               \"date_added\" : \"2016-12-27 12:01:51\"\n           },\n       \"status\": true,\n       \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Missing some params\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Change"
  },
  {
    "type": "post",
    "url": "clientorders",
    "title": "Get Client Orders",
    "version": "1.0.0",
    "name": "clientorders",
    "group": "Get_clients_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "client_id",
            "description": "<p>unique client ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "sort",
            "description": "<p>param for sorting orders(total/date_added/completed/cancelled).</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>ID of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "order_number",
            "description": "<p>Number of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "status",
            "description": "<p>Status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "total",
            "description": "<p>Total sum of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Date",
            "optional": false,
            "field": "date_added",
            "description": "<p>Date added of the order.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\"\n  {\n      \"orders\":\n         {\n            \"order_id\" : \"1\",\n            \"order_number\" : \"1\",\n            \"status\" : \"Complete\",\n            \"currency_code\": \"UAH\",\n            \"total\" : \"106.00\",\n            \"date_added\" : \"2016-12-09 16:17:02\"\n         },\n         {\n            \"order_id\" : \"2\",\n            \"order_number\" : \"2\",\n            \"currency_code\": \"UAH\",\n            \"status\" : \"Canceled\",\n            \"total\" : \"506.00\",\n            \"date_added\" : \"2016-10-19 16:00:00\"\n         }\n   },\n   \"Status\" : true,\n   \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "{\n     \"Error\" : \"You have not specified ID\",\n     \"version\": 1.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_clients_info"
  },
  {
    "type": "post",
    "url": "clientinfo",
    "title": "Clientinfo",
    "version": "1.0.0",
    "name": "getClientInfo",
    "group": "Get_clients_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "client_id",
            "description": "<p>unique client ID.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "client_id",
            "description": "<p>ID of the client.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "fio",
            "description": "<p>Client's FIO.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "total",
            "description": "<p>Total sum of client's orders.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "quantity",
            "description": "<p>Total quantity of client's orders.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "email",
            "description": "<p>Client's email.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "phone",
            "description": "<p>Client's telephone.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "cancelled",
            "description": "<p>Total quantity of cancelled orders.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "completed",
            "description": "<p>Total quantity of completed orders.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\"\n  {\n        \"client_id\" : \"88\",\n        \"fio\" : \"Anton Kiselev\",\n        \"total\" : \"1006.00\",\n        \"quantity\" : \"5\",\n        \"cancelled\" : \"1\",\n        \"completed\" : \"2\",\n        \"email\" : \"client@mail.ru\",\n        \"currency_code\": \"UAH\",\n        \"phone\" : \"13456789\"\n  },\n  \"Status\" : true,\n  \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "{\n     \"Error\" : \"Not one client found\",\n     \"version\": 1.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_clients_info"
  },
  {
    "type": "post",
    "url": "getclients",
    "title": "Get Clients",
    "version": "1.0.0",
    "name": "getclients",
    "group": "Get_clients_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "page",
            "description": "<p>number of the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "limit",
            "description": "<p>limit of the orders for the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "fio",
            "description": "<p>full name of the client.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "sort",
            "description": "<p>param for sorting clients(sum/quantity/date_added).</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "client_id",
            "description": "<p>ID of the client.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "fio",
            "description": "<p>Client's FIO.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "total",
            "description": "<p>Total sum of client's orders.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "quantity",
            "description": "<p>Total quantity of client's orders.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\"\n  {\n    \"clients\"\n     {\n         {\n             \"client_id\" : \"88\",\n             \"fio\" : \"Anton Kiselev\",\n             \"total\" : \"1006.00\",\n             \"currency_code\": \"UAH\",\n             \"quantity\" : \"5\"\n         },\n         {\n             \"client_id\" : \"10\",\n             \"fio\" : \"Vlad Kochergin\",\n             \"currency_code\": \"UAH\",\n             \"total\" : \"555.00\",\n             \"quantity\" : \"1\"\n         }\n     }\n   },\n   \"Status\" : true,\n   \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "{\n     \"Error\" : \"Not one client found\",\n     \"version\": 1.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_clients_info"
  },
  {
    "type": "post",
    "url": "statistic",
    "title": "Statistic",
    "version": "1.0.0",
    "name": "statistic",
    "group": "Get_dashboard_statistics",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "filter",
            "description": "<p>Period for filter(day/week/month/year).</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "xAxis",
            "description": "<p>Period of the selected filter.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "Clients",
            "description": "<p>Clients for the selected period.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "Orders",
            "description": "<p>Orders for the selected period.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "total_sales",
            "description": "<p>Sum of sales of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "sale_year_total",
            "description": "<p>Sum of sales of the current year.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "orders_total",
            "description": "<p>Total orders of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "clients_total",
            "description": "<p>Total clients of the shop.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "   HTTP/1.1 200 OK\n {\n         \"response\": {\n             \"xAxis\": [\n                1,\n                2,\n                3,\n                4,\n                5,\n                6,\n                7\n            ],\n            \"clients\": [\n                0,\n                0,\n                0,\n                0,\n                0,\n                0,\n                0\n            ],\n            \"orders\": [\n                1,\n                0,\n                0,\n                0,\n                0,\n                0,\n                0\n            ],\n            \"total_sales\": \"1920.00\",\n            \"sale_year_total\": \"305.00\",\n            \"currency_code\": \"UAH\",\n            \"orders_total\": \"4\",\n            \"clients_total\": \"3\"\n         },\n         \"status\": true,\n         \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\": \"Unknown filter set\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_dashboard_statistics"
  },
  {
    "type": "post",
    "url": "orderhistory",
    "title": "Get Order History",
    "version": "1.0.0",
    "name": "getOrderHistory",
    "group": "Get_orders_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>unique order ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>Status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "order_status_id",
            "description": "<p>ID of the status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Date",
            "optional": false,
            "field": "date_added",
            "description": "<p>Date of adding status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "comment",
            "description": "<p>Some comment added from manager.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "statuses",
            "description": "<p>Statuses list for order.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "HTTP/1.1 200 OK\n  {\n      \"response\":\n          {\n              \"orders\":\n                 {\n                     {\n                         \"name\": \"Отклонен\",\n                         \"order_status_id\": \"5\",\n                         \"date_added\": \"2017-05-07 16:05:37\"\n                     },\n                  },\n               \"statuses\":\n                   {\n                     {\n                          \"name\": \"Обработан\",\n                          \"order_status_id\": \"1\",\n                          \"language_id\": \"1\"\n                      },\n                      {\n                          \"name\": \"Выполнен\",\n                          \"order_status_id\": \"2\",\n                          \"language_id\": \"1\"\n                      },\n                    }\n          },\n      \"status\": true,\n      \"version\": 1.0\n  }",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n     \"error\": \"Can not found any statuses for order with id = 5\",\n     \"version\": 1.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_orders_info"
  },
  {
    "type": "post",
    "url": "orderinfo",
    "title": "Get Order Info",
    "version": "1.0.0",
    "name": "orderinfo",
    "group": "Get_orders_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>Unique order ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>Your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array[]",
            "optional": false,
            "field": "response",
            "description": "<p>Array with content response.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.order_number",
            "description": "<p>Number of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.fio",
            "description": "<p>Client's FIO.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.status",
            "description": "<p>Status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.email",
            "description": "<p>Client's email.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.phone",
            "description": "<p>Client's phone.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.total",
            "description": "<p>Total sum of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Date",
            "optional": false,
            "field": "response.date_added",
            "description": "<p>Date added of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "statuses",
            "description": "<p>Statuses list for order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "statuses.name",
            "description": "<p>Status name.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "statuses.order_status_id",
            "description": "<p>Order id.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "statuses.language_id",
            "description": "<p>Language id.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "options",
            "description": "<p>Options list for order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "options.optionId",
            "description": "<p>Option id.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "options.name",
            "description": "<p>Option name.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "options.values",
            "description": "<p>Option attributes.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "options.value.variant_id",
            "description": "<p>Variant id.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "options.value.name",
            "description": "<p>Variant name.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n     \"response\" :\n         {\n             \"order_number\" : \"6\",\n             \"currency_code\": \"RUB\",\n             \"fio\" : \"Anton Kiselev\",\n             \"email\" : \"client@mail.ru\",\n             \"phone\" : \"056 000-11-22\",\n             \"date_added\" : \"2016-12-24 12:30:46\",\n             \"total\" : \"1405.00\",\n             \"status\" : \"Отклонен\",\n             \"statuses\" :\n                 {\n                      {\n                         \"name\": \"Обработан\",\n                         \"order_status_id\": \"1\",\n                         \"language_id\": \"1\"\n                      },\n                      {\n                         \"name\": \"Выполнен\",\n                         \"order_status_id\": \"2\",\n                         \"language_id\": \"1\"\n                      },\n                      {\n                         \"name\": \"Открыт\",\n                         \"order_status_id\": \"3\",\n                         \"language_id\": \"1\"\n                      },\n                   }\n             },\n              \"options\": [\n                   {\n                      \"optionId\": \"3\",\n                      \"name\": \"Size\",\n                      \"values\": [\n                          {\n                              \"variant_id\": \"12\",\n                              \"name\": \"Small\"\n                          },\n                          {\n                              \"variant_id\": \"13\",\n                              \"name\": \"Medium\"\n                          },\n                          {\n                              \"variant_id\": \"14\",\n                              \"name\": \"Large\"\n                          },\n                          {\n                              \"variant_id\": \"15\",\n                              \"name\": \"X Large\"\n                          },\n                          {\n                              \"variant_id\": \"16\",\n                              \"name\": \"XX Large\"\n                          }\n                      ]\n                  },\n                  {\n                      \"optionId\": \"4\",\n                      \"name\": \"Color\",\n                      \"values\": [\n                          {\n                              \"variant_id\": \"17\",\n                              \"name\": \"Black/White/White\"\n                          },\n                          {\n                              \"variant_id\": \"18\",\n                              \"name\": \"Dark Navy/White/White\"\n                          },\n                          {\n                              \"variant_id\": \"19\",\n                              \"name\": \"White/Prime Green\"\n                          }\n                      ]\n                  }\n              ]\n     \"status\" : true,\n     \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Can not found order with id = 5\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_orders_info"
  },
  {
    "type": "post",
    "url": "orderproducts",
    "title": "Get Order Products",
    "version": "1.0.0",
    "name": "orderproducts",
    "group": "Get_orders_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "ID",
            "optional": false,
            "field": "order_id",
            "description": "<p>unique order id.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array[]",
            "optional": false,
            "field": "response",
            "description": "<p>Array with content response.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array[]",
            "optional": false,
            "field": "response.products",
            "description": "<p>Array with products.</p>"
          },
          {
            "group": "Success 200",
            "type": "Url",
            "optional": false,
            "field": "response.products.image",
            "description": "<p>Picture of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.quantity",
            "description": "<p>Quantity of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.products.name",
            "description": "<p>Name of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.products.model",
            "description": "<p>Model of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.Price",
            "description": "<p>Price of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.total_order_price",
            "description": "<p>Total sum of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.total_price",
            "description": "<p>Sum of product's prices.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.products.currency_code",
            "description": "<p>Сurrency of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.shipping_price",
            "description": "<p>Cost of the shipping.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.total",
            "description": "<p>Total order sum.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "response.products.product_id",
            "description": "<p>Unique product id.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array[]",
            "optional": false,
            "field": "response.products.options",
            "description": "<p>Array options.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n     \"response\":\n         {\n             \"products\": [\n             {\n                 \"image\" : \"http://magento_site_url/media/catalog/product/cache/1/thumbnail/200x200/9df78eab33525d08d6e5fb8d27136e95/w/p/wpd005t.jpg\",\n                 \"name\" : \"DUMBO Boyfriend Jea\",\n                 \"model\": \"P0222KUH4T\",\n                 \"quantity\" : 1,\n                 \"price\" : 115.50,\n                 \"product_id\" : 427,\n                 \"options\": [\n                      {\n                          \"Color\": \"Black/White/White\"\n                      },\n                      {\n                          \"Size\": \"Small\"\n                      }\n                  ]\n             },\n             {\n                 \"image\" : \"http://magento_site_url/media/catalog/product/cache/1/thumbnail/200x200/9df78eab33525d08d6e5fb8d27136e95/h/d/hdd006_1.jpg\",\n                 \"name\" : \"Geometric Candle Holders\",\n                 \"model\": \"GGGHHIOJIJ33\",\n                 \"quantity\" : 3,\n                 \"price\" : 45.00,\n                 \"product_id\" : 391,\n                 \"options\": [\n                      {\n                          \"Color\": \"Black/White/White\"\n                      },\n                      {\n                          \"Size\": \"Small\"\n                      }\n                  ]\n              }\n           ],\n           \"total_order_price\":\n             {\n                  \"total_discount\": 0,\n                  \"total_price\": 250.50,\n                   \"currency_code\": \"RUB\",\n                  \"shipping_price\": 36.75,\n                  \"total\": 287.25\n              }\n\n        },\n     \"status\": true,\n     \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n     \"error\": \"Can not found any products in order with id = 10\",\n     \"version\": 1.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_orders_info"
  },
  {
    "type": "post",
    "url": "orders",
    "title": "Get Orders",
    "version": "1.0.0",
    "name": "orders",
    "group": "Get_orders_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "page",
            "defaultValue": "0",
            "description": "<p>number of the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "limit",
            "defaultValue": "9999",
            "description": "<p>limit of the orders for the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": true,
            "field": "fio",
            "description": "<p>full name of the client.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": true,
            "field": "order_status_id",
            "description": "<p>unique id of the order.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": true,
            "field": "min_price",
            "defaultValue": "1",
            "description": "<p>min price of order.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": true,
            "field": "max_price",
            "defaultValue": "max order price",
            "description": "<p>max price of order.</p>"
          },
          {
            "group": "Parameter",
            "type": "Date",
            "optional": true,
            "field": "date_min",
            "description": "<p>min date adding of the order.</p>"
          },
          {
            "group": "Parameter",
            "type": "Date",
            "optional": true,
            "field": "date_max",
            "description": "<p>max date adding of the order.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "orders",
            "description": "<p>Array of the orders.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "statuses",
            "description": "<p>Array of the order statuses.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>ID of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "order_number",
            "description": "<p>Number of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "fio",
            "description": "<p>Client's FIO.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "status",
            "description": "<p>Status of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "order[currency_code]",
            "description": "<p>currency of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "total",
            "description": "<p>Total sum of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Date",
            "optional": false,
            "field": "date_added",
            "description": "<p>Date added of the order.</p>"
          },
          {
            "group": "Success 200",
            "type": "Date",
            "optional": false,
            "field": "total_quantity",
            "description": "<p>Total quantity of the orders.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\"\n  {\n     \"orders\":\n     {\n           {\n            \"order_id\" : \"1\",\n            \"order_number\" : \"1\",\n            \"fio\" : \"Anton Kiselev\",\n            \"status\" : \"Complete\",\n            \"total\" : \"106.00\",\n            \"date_added\" : \"2016-12-09 16:17:02\",\n            \"currency_code\": \"RUB\"\n            },\n           {\n            \"order_id\" : \"2\",\n            \"order_number\" : \"2\",\n            \"fio\" : \"Vlad Kochergin\",\n            \"status\" : \"Pending\",\n            \"total\" : \"506.00\",\n            \"date_added\" : \"2016-10-19 16:00:00\",\n            \"currency_code\": \"RUB\"\n            }\n      },\n      \"statuses\" :\n      {\n                      {\n                         \"name\": \"Обработан\",\n                         \"order_status_id\": \"1\",\n                         \"language_id\": \"1\"\n                      },\n                      {\n                         \"name\": \"Выполнен\",\n                         \"order_status_id\": \"2\",\n                         \"language_id\": \"1\"\n                      },\n                      {\n                         \"name\": \"Открыт\",\n                         \"order_status_id\": \"3\",\n                         \"language_id\": \"1\"\n                      },\n      },\n      \"currency_code\": \"RUB\",\n      \"total_quantity\": 50,\n      \"total_sum\": \"2026.00\",\n      \"max_price\": \"1405.00\"\n  },\n  \"Status\" : true,\n  \"version\": 1.0.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n     \"version\": 1.0.0,\n     \"Status\" : false\n\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_orders_info"
  },
  {
    "type": "post",
    "url": "paymentanddelivery",
    "title": "Get Order Payment And Delivery",
    "version": "1.0.0",
    "name": "paymentanddelivery",
    "group": "Get_orders_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "order_id",
            "description": "<p>unique order ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "payment_method",
            "description": "<p>Payment method.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "shipping_method",
            "description": "<p>Shipping method.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "shipping_address",
            "description": "<p>Shipping address.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "HTTP/1.1 200 OK\n\n {\n     \"response\":\n         {\n             \"payment_method\" : \"Оплата при доставке\",\n             \"shipping_method\" : \"Доставка с фиксированной стоимостью доставки\",\n             \"shipping_address\" : \"проспект Карла Маркса 1, Днепропетровск, Днепропетровская область, Украина.\"\n         },\n     \"status\": true,\n     \"version\": 1.0\n }",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n {\n   \"error\": \"Can not found order with id = 90\",\n   \"version\": 1.0,\n   \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_orders_info"
  },
  {
    "type": "post",
    "url": "productinfo",
    "title": "Get Product Info",
    "version": "2.0.0",
    "name": "productinfo",
    "group": "Get_product_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "product_id",
            "description": "<p>unique product ID.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "product_id",
            "description": "<p>ID of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>Name of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "status",
            "description": "<p>Product Status.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "model",
            "description": "<p>Model of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "price",
            "description": "<p>Price of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "quantity",
            "description": "<p>Actual quantity of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "description",
            "description": "<p>Detail description of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "categoryName",
            "description": "<p>Category name of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "images",
            "description": "<p>Array of the images of the product.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\":\n  {\n      \"product_id\" : \"392\",\n      \"status\": \"Вкл.\",\n      \"name\" : \"Madison LX2200\",\n      \"model\": \"P0222KUH4T\",\n      \"price\" : \"425.00\",\n      \"currency_code\": \"UAH\"\n      \"quantity\" : \"2\",\n      \"categoryName\" : \"Настольные ПК\"\n      \"description\" : \"10x Optical Zoom with 24mm Wide-angle and close up.10.7-megapixel backside illuminated CMOS sensor for low light shooting.  3\" Multi-angle LCD. SD/SDXC slot. Full HD Video. High speed continuous shooting (up to 5 shots in approx one second) Built in GPS. Easy Panorama. Rechargable Li-ion battery. File formats: Still-JPEG, Audio- WAV, Movies-MOV. Image size: up to 4600x3400. Built in flash. 3.5\" x 5\" x 4\". 20oz.\",\n      \"images\" :\n      [\n          [\n             \"image_id\": \"1430\",\n             \"image\" : \"http://magento_site_url/media/catalog/product/cache/1/thumbnail/200x200/9df78eab33525d08d6e5fb8d27136e95/h/d/hde001a.jpg\",\n          ]\n      ]\n  },\n  \"Status\" : true,\n  \"version\": 2.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "{\n     \"Error\" : \"Can not found product with id = 10\",\n     \"version\": 2.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_product_info"
  },
  {
    "type": "post",
    "url": "productslist",
    "title": "Get Products List",
    "version": "2.0.0",
    "name": "productslist",
    "group": "Get_product_info",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "page",
            "description": "<p>number of the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "limit",
            "description": "<p>limit of the orders for the page.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>name of the product for search.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "product_id",
            "description": "<p>ID of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>Name of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "model",
            "description": "<p>Model of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "currency_code",
            "description": "<p>Default currency of the shop.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "price",
            "description": "<p>Price of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "quantity",
            "description": "<p>Actual quantity of the product.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "categoryName",
            "description": "<p>Category name.</p>"
          },
          {
            "group": "Success 200",
            "type": "Url",
            "optional": false,
            "field": "image",
            "description": "<p>Url to the product image.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n  \"Response\":\n  {\n     \"products\":\n     {\n          {\n            \"product_id\" : \"1\",\n            \"name\" : \"HTC Touch HD\",\n            \"model\": \"P0222KUH4T\",\n            \"price\" : \"100.00\",\n            \"currency_code\": \"UAH\",\n            \"quantity\" : \"83\",\n            \"categoryName\": \"LED телевизоры\",\n            \"image\" : \"http://site-url/image/catalog/demo/htc_touch_hd_1.jpg\"\n          },\n          {\n            \"product_id\" : \"2\",\n            \"name\" : \"iPhone\",\n            \"model\": \"P0222KUH4T\",\n            \"price\" : \"300.00\",\n            \"currency_code\": \"UAH\",\n            \"quantity\" : \"30\",\n            \"categoryName\": \"LED телевизоры\",\n            \"image\" : \"http://site-url/image/catalog/demo/iphone_1.jpg\"\n          }\n     }\n  },\n  \"Status\" : true,\n  \"version\": 2.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "{\n     \"Error\" : \"Not one product not found\",\n     \"version\": 2.0,\n     \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_product_info"
  },
  {
    "type": "post",
    "url": "productoptions",
    "title": "Get product options",
    "version": "1.0.0",
    "name": "productoptions",
    "group": "Get_product_options",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "product_id",
            "description": "<p>Unique product ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>Your unique token.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array[]",
            "optional": false,
            "field": "response",
            "description": "<p>Array with content response.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "response.options",
            "description": "<p>Options list for order.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.options.optionId",
            "description": "<p>Option id.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.options.name",
            "description": "<p>Option name.</p>"
          },
          {
            "group": "Success 200",
            "type": "Array",
            "optional": false,
            "field": "response.options.values",
            "description": "<p>Option attributes.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.options.value.variant_id",
            "description": "<p>Variant id.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "response.options.value.name",
            "description": "<p>Variant name.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "    HTTP/1.1 200 OK\n{\n     \"response\" :\n         {\n              \"options\": [\n                   {\n                      \"optionId\": \"3\",\n                      \"name\": \"Size\",\n                      \"values\": [\n                          {\n                              \"variant_id\": \"12\",\n                              \"name\": \"Small\"\n                          },\n                          {\n                              \"variant_id\": \"13\",\n                              \"name\": \"Medium\"\n                          },\n                          {\n                              \"variant_id\": \"14\",\n                              \"name\": \"Large\"\n                          },\n                          {\n                              \"variant_id\": \"15\",\n                              \"name\": \"X Large\"\n                          },\n                          {\n                              \"variant_id\": \"16\",\n                              \"name\": \"XX Large\"\n                          }\n                      ]\n                  },\n                  {\n                      \"optionId\": \"4\",\n                      \"name\": \"Color\",\n                      \"values\": [\n                          {\n                              \"variant_id\": \"17\",\n                              \"name\": \"Black/White/White\"\n                          },\n                          {\n                              \"variant_id\": \"18\",\n                              \"name\": \"Dark Navy/White/White\"\n                          },\n                          {\n                              \"variant_id\": \"19\",\n                              \"name\": \"White/Prime Green\"\n                          }\n                      ]\n                  }\n              ]\n     \"status\" : true,\n     \"version\": 1.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"You have not specified ID\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Get_product_options"
  },
  {
    "type": "post",
    "url": "deleteimage",
    "title": "Delete main image",
    "version": "2.0.0",
    "name": "deleteimage",
    "group": "Image",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "string",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "number",
            "optional": false,
            "field": "image_id",
            "description": "<p>Image id.</p>"
          },
          {
            "group": "Parameter",
            "type": "number",
            "optional": false,
            "field": "product_id",
            "description": "<p>Product id.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "status",
            "description": "<p>true.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"status\": true,\n    \"version\": 2.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Not enough parameters\",\n  \"version\": 2.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Image"
  },
  {
    "type": "post",
    "url": "mainimage",
    "title": "Set main image",
    "version": "2.0.0",
    "name": "mainimage",
    "group": "Image",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "string",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "number",
            "optional": false,
            "field": "image_id",
            "description": "<p>Image id.</p>"
          },
          {
            "group": "Parameter",
            "type": "number",
            "optional": false,
            "field": "product_id",
            "description": "<p>Product id.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "status",
            "description": "<p>true.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"status\": true,\n    \"version\": 2.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Not enough parameters\",\n  \"version\": 2.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Image"
  },
  {
    "type": "post",
    "url": "login",
    "title": "Login",
    "version": "1.0.0",
    "name": "Login",
    "group": "Login",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "username",
            "description": "<p>User unique username.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "password",
            "description": "<p>User's  password.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "os_type",
            "description": "<p>User's device's os_type for firebase notifications.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "device_token",
            "description": "<p>User's device's token for firebase notifications.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "token",
            "description": "<p>Token.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"version\": 1.0,\n    \"response\":\n    {\n       \"token\": \"e9cf23a55429aa79c3c1651fe698ed7b\",\n    }\n    \"status\": true\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\": \"Incorrect username or password\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Login"
  },
  {
    "type": "post",
    "url": "updateproduct",
    "title": "Update Product",
    "version": "2.0.0",
    "name": "updateproduct",
    "group": "Set_Product",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "Token",
            "optional": false,
            "field": "token",
            "description": "<p>your unique token.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "product_id",
            "description": "<p>unique product ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "quantity",
            "description": "<p>unique product ID.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>new product name.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "description",
            "description": "<p>new product description.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "model",
            "description": "<p>new product model.</p>"
          },
          {
            "group": "Parameter",
            "type": "Number",
            "optional": false,
            "field": "status",
            "description": "<p>new product status.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "name",
            "description": "<p>Name of the new status.</p>"
          },
          {
            "group": "Success 200",
            "type": "String",
            "optional": false,
            "field": "date_added",
            "description": "<p>Date of adding status.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"status\": true,\n    \"version\": 2.0\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\" : \"Missing some params\",\n  \"version\": 2.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Set_Product"
  },
  {
    "type": "post",
    "url": "deletedevicetoken",
    "title": "Delete User Device Token",
    "version": "1.0.0",
    "name": "deleteUserDeviceToken",
    "group": "Tokens",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "old_token",
            "description": "<p>User's device's token for firebase notifications.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "status",
            "description": "<p>true.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"response\":\n    {\n       \"status\": true,\n       \"version\": 1.0\n    }\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\": \"Missing some params\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Tokens"
  },
  {
    "type": "post",
    "url": "updatedevicetoken",
    "title": "Update User Device Token",
    "version": "1.0.0",
    "name": "updateUserDeviceToken",
    "group": "Tokens",
    "parameter": {
      "fields": {
        "Parameter": [
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "new_token",
            "description": "<p>User's device's new token for firebase notifications.</p>"
          },
          {
            "group": "Parameter",
            "type": "String",
            "optional": false,
            "field": "old_token",
            "description": "<p>User's device's old token for firebase notifications.</p>"
          }
        ]
      }
    },
    "success": {
      "fields": {
        "Success 200": [
          {
            "group": "Success 200",
            "type": "Number",
            "optional": false,
            "field": "version",
            "description": "<p>Current API version.</p>"
          },
          {
            "group": "Success 200",
            "type": "Boolean",
            "optional": false,
            "field": "status",
            "description": "<p>true.</p>"
          }
        ]
      },
      "examples": [
        {
          "title": "Success-Response:",
          "content": "  HTTP/1.1 200 OK\n{\n    \"response\":\n    {\n       \"status\": true,\n       \"version\": 1.0\n    }\n}",
          "type": "json"
        }
      ]
    },
    "error": {
      "examples": [
        {
          "title": "Error-Response:",
          "content": "\n{\n  \"error\": \"Missing some params\",\n  \"version\": 1.0,\n  \"Status\" : false\n}",
          "type": "json"
        }
      ]
    },
    "filename": "app/addons/module_admin/controllers/frontend/module-admin.php",
    "groupTitle": "Tokens"
  }
] });
