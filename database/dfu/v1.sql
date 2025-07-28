update property_records pr, predio_avaluos pa set appraisal_value = pa.valor_avaluo where pa.predio_id = pr.property_id and pa.vigencia = pr.fiscal_year;
select count(id) as `count`, id from property_records pr order by `count` desc;
