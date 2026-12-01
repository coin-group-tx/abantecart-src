<?php

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

class ModelSalePromotion extends Model
{
    /**
     * @param array $data
     * @return int
     * @throws AException
     */
    public function addPromotion($data = [])
    {
        $data['start_date'] = $data['start_date']
            ? dateDisplay2ISO(
                $data['start_date'],
                $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
            )
            : '';
        $data['end_date'] = $data['end_date']
            ? dateDisplay2ISO(
                $data['end_date'],
                $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
            )
            : '';

        $data['promotion_type'] = $data['promotion_type'] ?? 'global';
        $sql = "INSERT INTO `".$this->db->table('promotions')."`
                (`status`,`promotion_type`,`start_date`,`end_date`,`stop`,`priority`,`date_added`)
                VALUES ('".(int) $data['status']."',
                        '".$this->db->escape($data['promotion_type'])."',
                        ".($data['start_date'] ? "'".$this->db->escape($data['start_date'])."'" : "NULL").",
                        ".($data['end_date'] ? "'".$this->db->escape($data['end_date'])."'" : "NULL").",
                        '".(int) $data['stop']."',
                        '".(int) $data['priority']."',
                        NOW() )";
        $this->db->query($sql);
        $promotion_id = $this->db->getLastId();

        $this->language->replaceDescriptions(
            'promotion_descriptions',
            ['promotion_id' => (int) $promotion_id],
            [
                $this->language->getContentLanguageID() => [
                    'name'              => $data['name'],
                    'description'       => $data['description'],
                    'description_short' => $data['description_short'],
                    'date_added'        => dateInt2ISO(time()),
                ],
            ]
        );
        $this->cache->remove('promotions');
        return $promotion_id;
    }

    /**
     * @param int $promotion_id
     * @param array $data
     * @return void
     * @throws AException
     */
    public function editPromotion(int $promotion_id, array $data)
    {
        $language_id = (int) $this->language->getContentLanguageID();

        if (isset($data['start_date'])) {
            $data['start_date'] = $data['start_date']
                ? dateDisplay2ISO(
                    $data['start_date'],
                    $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
                )
                : date('Y-m-d H:i:s');
        }
        if (isset($data['end_date'])) {
            $data['end_date'] = $data['end_date']
                ? dateDisplay2ISO(
                    $data['end_date'],
                    $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
                )
                : '';
        }

        $data['promotion_type'] = $data['promotion_type'] ?? 'global';

        $update_arr = [];
        $allowed_fields = ['name', 'description', 'description_short'];
        foreach ($allowed_fields as $field_name) {
            if (isset($data[$field_name])) {
                $update_arr[$field_name] = $data[$field_name];
            }
        }

        if ($update_arr) {
            $update_arr['date_added'] = dateInt2ISO(time());
            $this->language->replaceDescriptions(
                'promotion_descriptions',
                ['promotion_id' => (int) $promotion_id],
                [$language_id => $update_arr]
            );
        }

        $allowed_fields = [
            'conditions'       => '',
            'bonuses'          => '',
            'start_date'       => '',
            'end_date'         => '',
            'priority'         => 'int',
            'stop'             => 'int',
            'promotion_type'   => '',
            'status'           => 'int',
            'number_of_usages' => 'int',
        ];
        $sql = "UPDATE `".$this->db->table('promotions')."`
                SET ";
        $tmp = [];
        foreach (array_keys($allowed_fields) as $field_name) {
            if (isset($data[$field_name])) {
                $data[$field_name] = in_array($field_name, ['bonuses', 'conditions'])
                    ? serialize($data[$field_name])
                    : $data[$field_name];
                $tmp[] = "`".$field_name."` = '"
                    .($allowed_fields[$field_name] == 'int'
                        ? (int) $data[$field_name]
                        : $this->db->escape($data[$field_name]))."'\n";
            }
        }
        $sql .= implode(', ', $tmp);
        $sql .= " WHERE promotion_id='".$promotion_id."'";
        if ($tmp) {
            $this->db->query($sql);
        }
        $this->cache->remove('promotions');
    }

    /**
     * @param int $promotion_id
     * @return bool
     * @throws AException
     */
    public function deletePromotion(int $promotion_id)
    {
        $promotion_id = (int) $promotion_id;
        if (!$promotion_id) {
            return false;
        }

        $sql[] = "DELETE FROM `".$this->db->table('promotions')."` 
                WHERE promotion_id = '".$promotion_id."'";
        $sql[] = "DELETE FROM `".$this->db->table('promotion_descriptions')."` 
                WHERE promotion_id = '".$promotion_id."'";
        foreach ($sql as $s) {
            $this->db->query($s);
        }
        $this->cache->remove('promotions');
        return true;
    }

    /**
     * @param array $filter
     * @param string $mode
     * @return array|mixed
     * @throws AException
     */
    public function getPromotions(array $filter, $mode = '')
    {
        $language_id = (int)$filter['language_id'] ?: $this->language->getContentLanguageID();
        if ($mode == 'total_only') {
            $sql = "SELECT COUNT(*) as total
                    FROM ".$this->db->table('promotions')." p
                    LEFT JOIN ".$this->db->table('promotion_descriptions')." pd
                        ON (p.promotion_id = pd.promotion_id AND pd.language_id = '".$language_id."')";
        } else {
            $sql = "SELECT pd.*, p.*
                    FROM ".$this->db->table('promotions')." p
                    LEFT JOIN ".$this->db->table('promotion_descriptions')." pd
                        ON (p.promotion_id = pd.promotion_id AND pd.language_id = '".$language_id."')";
        }

        if ($filter['subsql_filter']) {
            $sql .= " WHERE ".$filter['subsql_filter'];
        }

        $sort_data = [
            'name'          => 'pd.name',
            'status'        => 'p.status',
            'priority'      => 'p.priority',
            'date_modified' => 'p.date_modified',
            'daterange'     => '(COALESCE(p.end_date,NOW()) - p.start_date) ',
        ];

        if (isset($filter['sort']) && in_array($filter['sort'], array_keys($sort_data))) {
            $sql .= " ORDER BY ".$sort_data[$filter['sort']];
        } else {
            $sql .= " ORDER BY pd.name";
        }

        if (isset($filter['order']) && ($filter['order'] == 'DESC')) {
            $sql .= " DESC";
        } else {
            $sql .= " ASC";
        }

        if (isset($filter['start']) || isset($filter['limit'])) {
            if ($filter['start'] < 0) {
                $filter['start'] = 0;
            }

            if ($filter['limit'] < 1) {
                $filter['limit'] = 20;
            }

            $sql .= $mode != 'total_only' ? " LIMIT ".(int) $filter['start'].",".(int) $filter['limit'] : '';
        }

        $result = $this->db->query($sql);

        if ($mode == 'total_only') {
            $output = $result->row['total'];
        } else {
            $output = $result->rows;
        }
        return $output;
    }

    /**
     * @param int $promotion_id
     * @param int $language_id
     * @return array
     * @throws AException
     */
    public function getPromotion(int $promotion_id, int $language_id = 0)
    {
        $promotion_id = (int) $promotion_id;
        $language_id = (int) $language_id;
        if (!$language_id) {
            $language_id = (int) $this->language->getContentLanguageID();
        }

        $sql = "SELECT  pd.*, p.*
                FROM `".$this->db->table('promotions')."` p
                LEFT JOIN `".$this->db->table('promotion_descriptions')."` pd
                    ON (pd.promotion_id = p.promotion_id AND pd.language_id = '".$language_id."')
                WHERE p.promotion_id='".$promotion_id."'";
        $result = $this->db->query($sql);
        return $result->row;
    }
}